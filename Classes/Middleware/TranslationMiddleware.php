<?php

/*
 * This file is part of TYPO3 CMS-based extension "deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate\Middleware;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use Werkraum\DeeplTranslate\DeepL\DeepL;
use Werkraum\DeeplTranslate\DocumentProcessor\DocumentProcessorChain;
use Werkraum\DeeplTranslate\Dom\DomDocumentService;
use Werkraum\DeeplTranslate\Middleware\Event\BeforeSettingTranslationIntoCacheEvent;
use Werkraum\DeeplTranslate\Middleware\Event\BeforeTranslatingMainContentEvent;
use Werkraum\DeeplTranslate\Middleware\Event\CacheIdentifierEvent;
use Werkraum\DeeplTranslate\Middleware\Event\IsTranslationAllowedEvent;
use Werkraum\DeeplTranslate\Site\Entity\SiteLanguage as DeeplSiteLanguage;
use Werkraum\DeeplTranslate\StringUtility;
use Werkraum\DeeplTranslate\Translation\DirectTranslator;
use Werkraum\DeeplTranslate\Translation\Segment\SegmentRepository;
use Werkraum\DeeplTranslate\Translation\SegmentTranslator;
use Werkraum\DeeplTranslate\Translation\TranslationJob;
use Werkraum\DeeplTranslate\Translation\TranslationParameters;
use Werkraum\DeeplTranslate\Translation\IncompleteTranslationException;
use Werkraum\DeeplTranslate\Translation\TranslationScope;

class TranslationMiddleware implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const MAIN_CONTENT_JOB = 'mainContent';

    public function __construct(
        protected EventDispatcherInterface $eventDispatcher,
        protected DocumentProcessorChain $processorChain,
        protected FrontendInterface $cache,
        private Context $context,
        protected DomDocumentService $domDocumentService,
        private CacheHashCalculator $cacheHashCalculator,
        private DirectTranslator $directTranslator,
        private SegmentTranslator $segmentTranslator,
        private SegmentRepository $segmentRepository,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $backendUserLoggedIn = $this->context->getPropertyFromAspect('backend.user', 'isLoggedIn', false);
        // do not translate anything if a backenduser is logged in to prevent admin_panel overlay in translation result or anything similar!
        if ($backendUserLoggedIn) {
            return $handler->handle($request);
        }
        /** @var IsTranslationAllowedEvent $event */
        $event = $this->eventDispatcher->dispatch(new IsTranslationAllowedEvent($request));
        if (!$event->isAllowed()) {
            return $handler->handle($request);
        }

        $response = null;
        /** @var Site $site */
        $site = $request->getAttribute('site', null);
        /** @var PageArguments $pageArguments */
        $pageArguments = $request->getAttribute('routing', null);
        /** @var SiteLanguage $originalLanguage */
        $originalLanguage = $request->getAttribute('language', $site->getDefaultLanguage());
        $requestedLanguage = strtoupper(trim((string)($request->getParsedBody()['deepl'] ?? $request->getQueryParams()['deepl'] ?? null)));
        $targetSourceLanguage = DeeplSiteLanguage::getDeeplSourceLanguage($originalLanguage) ?? (int)$site->getConfiguration()['default_deepl_source_language'];

        $config = GeneralUtility::makeInstance(ExtensionConfiguration::class)
            ->get('wr_deepl_translate');

        try {
            // render the site with a specified language if not disabled
            if ($originalLanguage->getLanguageId() !== $targetSourceLanguage) {
                $language = $site->getLanguageById($targetSourceLanguage);
                $subRequest = $request
                    ->withAttribute('originalLanguage', $originalLanguage)
                    ->withAttribute('language', $language)
                ;
            } else {
                $language = $originalLanguage;
                $subRequest = clone $request;
            }
            $response = $handler->handle($subRequest);

            // prepare the content for deepl
            $body = $response->getBody();
            $body->rewind();
            $contents = $response->getBody()->getContents();

            $cacheIdentifier = md5((string)(clone $subRequest->getUri())
                ->withQuery('')
                ->withFragment(''));
            $cacheVariant = $this->getCacheVariant($subRequest, $pageArguments);
            if ($cacheVariant !== '') {
                $cacheIdentifier = md5($cacheIdentifier . $cacheVariant);
            }

            $cacheIdentifier = md5($cacheIdentifier . $requestedLanguage . $targetSourceLanguage);

            /** @var CacheIdentifierEvent $event */
            $event = $this->eventDispatcher->dispatch(new CacheIdentifierEvent($subRequest, $cacheIdentifier));
            $cacheIdentifier = $event->getCacheIdentifier();

            $tags = [
                "deeplPageId_{$pageArguments->getPageId()}", // flush by page id
                "deeplPage_{$pageArguments->getPageId()}_{$requestedLanguage}", // used for cache overview
                'deepl_translations', // flush all
            ];
            // with translation memory a changed page is cheap to translate again: only changed
            // text costs, so the cached translation is valid only for the page it was made from
            $translationMemory = (bool)($config['translationMemory'] ?? true);
            if ($translationMemory && !$this->segmentRepository->isAvailable()) {
                // until the database analyzer created the tables after an update, translate as before
                $translationMemory = false;
                $this->logger->warning('The translation memory is enabled, but its tables do not exist. Create them in Admin Tools > Maintenance > Analyze Database Structure.');
            }
            $sourceHash = $translationMemory ? \hash('xxh128', $contents) : null;

            if (($translation = $this->getCachedTranslation($cacheIdentifier, $sourceHash, $tags)) === null) {
                $deepL = GeneralUtility::makeInstance(DeepL::class);

                $domDocument = $this->domDocumentService->fromStringContent($contents);

                $processors = $this->processorChain->getProcessors();
                foreach ($processors as $processor) {
                    $processor->extractFromDocument($domDocument);
                }

                $mainContent = $domDocument->saveHTML();
                unset($domDocument);
                // whitespace between tags is kept: removing it glues inline elements together
                // (e.g. two adjacent spans are translated as one sentence)
                // replace non-closing <br> with self-closing one <br/>
                $mainContent = str_replace('<br>', '<br/>', $mainContent);
                // DeepL bills whitespace, collapse indentation inside text nodes as well
                $collapseWhitespace = (bool)($config['collapseWhitespace'] ?? true);
                if ($collapseWhitespace) {
                    $mainContent = StringUtility::collapseWhitespace($mainContent);
                }

                /** @var BeforeTranslatingMainContentEvent $event */
                $event = $this->eventDispatcher->dispatch(new BeforeTranslatingMainContentEvent($mainContent));
                $mainContent = $event->getMainContent();

                // collect the texts of all processors and the remaining document, translate them together
                $jobs = [];
                foreach ($processors as $index => $processor) {
                    $toTranslate = $processor->getTextsForTranslation();
                    if (empty($toTranslate)) {
                        continue;
                    }
                    if ($collapseWhitespace) {
                        $toTranslate = \array_map(
                            static fn ($text) => \is_string($text) ? StringUtility::collapseWhitespace($text) : $text,
                            $toTranslate
                        );
                    }
                    $jobs[$index] = new TranslationJob($toTranslate, $processor->sendMultipleTranslationRequests());
                }
                $jobs[self::MAIN_CONTENT_JOB] = new TranslationJob([$mainContent], true);

                $parameters = TranslationParameters::fromConfiguration(
                    $config,
                    $language->getLocale()->getLanguageCode(),
                    $requestedLanguage,
                    $deepL->supportsFormality($requestedLanguage)
                );
                $translator = $translationMemory ? $this->segmentTranslator : $this->directTranslator;
                // a page translated in part is cached only until DeepL is asked again
                $lifetime = null;
                try {
                    $results = $translator->translate($jobs, $parameters, new TranslationScope((int)$pageArguments?->getPageId()));
                } catch (IncompleteTranslationException $exception) {
                    if (!(bool)($config['partialTranslation'] ?? true)) {
                        throw $exception;
                    }
                    $this->logger->warning('The page ' . $pageArguments->getPageId() . ' is translated into ' . $requestedLanguage . ' in part: ' . $exception->getMessage());
                    $results = $exception->results;
                    $lifetime = DeepL::quotaRetryInterval($config);
                }

                foreach ($processors as $index => $processor) {
                    if (isset($jobs[$index])) {
                        $processor->setTranslations($results[$index] ?? []);
                    }
                }
                $mainTranslation = (string)($results[self::MAIN_CONTENT_JOB][0] ?? '');

                // build the translated response
                $translatedDocument = $this->domDocumentService->fromStringContent($mainTranslation);

                foreach (\array_reverse($this->processorChain->getProcessors()) as $processor) {
                    $processor->embedInDocument($translatedDocument);
                }
                // a translation that lost the structure of the page must not be cached
                if ($translatedDocument->getElementsByTagName('head')->length === 0 || $translatedDocument->getElementsByTagName('body')->length === 0) {
                    throw new \RuntimeException('The translation of page ' . $pageArguments->getPageId() . ' into ' . $requestedLanguage . ' has no head or body', 1765300000);
                }

                $translation = $translatedDocument->saveHTML();
                unset($translatedDocument);
                // put result into cache
                /** @var BeforeSettingTranslationIntoCacheEvent $event */
                $event = $this->eventDispatcher->dispatch(new BeforeSettingTranslationIntoCacheEvent($translation, $tags, $cacheIdentifier));
                $this->cache->set(
                    $event->getCacheIdentifier(),
                    $sourceHash === null ? $event->getText() : ['source' => $sourceHash, 'translation' => $event->getText()],
                    $event->getTags(),
                    $lifetime
                );
            }

            if (!$response instanceof ResponseInterface) {
                $response = new Response();
            }

            // extract stylesheets and scripts from original response and embed into translation to ensure
            // they are valid, e.g. after cache invalidation through TYPO3 backend
            $domDocument = $this->domDocumentService->fromStringContent($contents);

            $xpath = new \DOMXPath($domDocument);
            $xpathClassQuery = \PhpCss::toXpath('link[rel=stylesheet]');
            $sources = $xpath->query($xpathClassQuery);
            $styleSheets = [];
            /** @var \DOMNode $source */
            foreach ($sources as $source) {
                $styleSheets []= $source->ownerDocument->saveHTML($source);
                $source->parentNode->removeChild($source);
            }

            $xpathClassQuery = \PhpCss::toXpath('script[src]');
            $sources = $xpath->query($xpathClassQuery);
            $scripts = [];
            /** @var \DOMNode $source */
            foreach ($sources as $source) {
                $scripts []= $source->ownerDocument->saveHTML($source);
                $source->parentNode->removeChild($source);
            }

            $translatedDoc = $this->domDocumentService->fromStringContent($translation);

            $xpath = new \DOMXPath($translatedDoc);
            $xpathClassQuery = \PhpCss::toXpath('link[rel=stylesheet],script[src]');
            $sources = $xpath->query($xpathClassQuery);
            foreach ($sources as $source) {
                // delete any css/js file
                $source->parentNode->removeChild($source);
            }
            // append stylesheets to head
            $headNode = $translatedDoc->getElementsByTagName('head')
                ->item(0);
            foreach ($styleSheets as $element) {
                $tempDoc = $this->domDocumentService->fromStringContent($element);
                $tempElement = $tempDoc->documentElement;
                $tempNode = $translatedDoc->importNode($tempElement, true);
                $headNode->appendChild($tempNode->childNodes->item(0)->childNodes->item(0));
            }
            // append scripts to body
            $bodyNode = $translatedDoc->getElementsByTagName('body')
                ->item(0);
            foreach ($scripts as $element) {
                $tempDoc = $this->domDocumentService->fromStringContent($element);
                $tempElement = $tempDoc->documentElement;
                $tempNode = $translatedDoc->importNode($tempElement, true);
                $bodyNode->appendChild($tempNode->childNodes->item(0)->childNodes->item(0));
            }

            $isRtl = array_key_exists($requestedLanguage, array_flip(DeepL::RTL_LANGUAGES));
            if ($isRtl) {
                $translatedDoc->documentElement->setAttribute('dir', 'rtl');
            } else {
                $translatedDoc->documentElement->setAttribute('dir', 'ltr');
            }
            $translatedDoc->documentElement->setAttribute('lang', $requestedLanguage);

            $body = new Stream('php://temp', 'rw');
            $body->write($translatedDoc->saveHTML());
            $response = $response->withBody($body);
        } catch (\Throwable $exception) {
            if ($response instanceof ResponseInterface) {
                $this->logger->critical($exception->getMessage(), [
                    'content-length' => (string)$response->getBody()->getSize(),
                ]);
            } else {
                $this->logger->critical($exception->getMessage());
            }
        }

        // if no translation was found or created, just return the original response
        if (!$response instanceof ResponseInterface) {
            $response = $handler->handle($request);
        }

        $typoScriptConfigArray = $request->getAttribute('frontend.typoscript')?->getConfigArray();
        if (
            (!isset($typoScriptConfigArray['enableContentLengthHeader']) || $typoScriptConfigArray['enableContentLengthHeader'])
            && !$this->context->getPropertyFromAspect('backend.user', 'isLoggedIn', false)
            && !$this->context->getPropertyFromAspect('workspace', 'isOffline', false)
        ) {
            $response = $response->withHeader('Content-Length', (string)$response->getBody()->getSize());
        }

        return $response;
    }

    /**
     * The cached translation of the page, or null if there is none or it was made from
     * other content than $sourceHash. Without a $sourceHash every cached translation is valid.
     *
     * An entry written before translations were tied to their source is taken as made from
     * the current page, as it was before, so an update does not translate every page again.
     *
     * @param list<string> $tags
     */
    private function getCachedTranslation(string $cacheIdentifier, ?string $sourceHash, array $tags): ?string
    {
        $entry = $this->cache->get($cacheIdentifier);
        if (\is_string($entry)) {
            if ($sourceHash !== null) {
                $this->cache->set($cacheIdentifier, ['source' => $sourceHash, 'translation' => $entry], $tags);
            }
            return $entry;
        }
        if (!\is_array($entry) || !\is_string($entry['translation'] ?? null)) {
            return null;
        }
        if ($sourceHash !== null && ($entry['source'] ?? null) !== $sourceHash) {
            return null;
        }
        return $entry['translation'];
    }

    /**
     * Query arguments and the page type that select different content of the same URL.
     *
     * Only arguments relevant for the cHash count, the same TYPO3 uses for its page cache,
     * so tracking parameters such as utm_source or the deepl argument itself do not split
     * the cache. A request without such arguments keeps the identifier it had before.
     */
    private function getCacheVariant(ServerRequestInterface $request, ?PageArguments $pageArguments): string
    {
        $pageId = $pageArguments?->getPageId() ?? 0;
        $relevantParameters = $this->cacheHashCalculator->getRelevantParameters('id=' . $pageId . '&' . $request->getUri()->getQuery());
        unset($relevantParameters['id']);
        $pageType = $pageArguments?->getPageType() ?? '0';
        if ($relevantParameters === [] && ($pageType === '' || $pageType === '0')) {
            return '';
        }
        return \json_encode(['type' => $pageType, 'arguments' => $relevantParameters], \JSON_THROW_ON_ERROR);
    }
}
