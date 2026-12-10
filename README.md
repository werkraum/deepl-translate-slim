# What does it do?

Translate all your pages on demand, without additional configuration. You do not need to set up more than one language in TYPO3. Enable Translation targets in your site configuration and display a language menu with our [Menu Integration](#menu-integration) and you are ready to go.

+ Pages are only translated on demand
  + a middleware processes the response from TYPO3 and has it translated by DeepL
  + the translation process can be customized to your needs [Custom Translation Processing](#custom-translation-processing)
+ all translation targets are validated
  + e.g. if you disabled ``DK`` it is not possible to bypass this value
+ search bots are excluded by default (otherwise they could use up you api translation volume)
+ all fetched translations are stored in a separate [cache](#caching) (to further protect you api volume)

## Further Infos

[Demo Link (german)](https://deepl.werkraum.net/)

[first News (german)](https://werkraum.net/news/deepl-uebersetzungen-in-typo3)

[https://werkraum.net/typo3-deepl-integration (german)](https://werkraum.net/typo3-deepl-integration)

## Installation

``composer require werkraum/deepl-translate-slim``

## Extension Setup

You have to provide an ``authenticationKey``. Make sure to set the API Type to *pro* if you have a pro account.

![deepl_extension_settings.png](Resources/Public/Images/deepl_extension_settings.png)

### Global Configuration Values

| Key                | Description                                                                                                                                                    |
|--------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------|
| authenticationKey  | The authentication Key for the DeepL Api [Deepl API Key](https://support.deepl.com/hc/en-us/articles/360020695820-API-Key-for-DeepL-s-API)                     |
| host               | The API Type. Free and Pro have different Endpoints.  [Free and Pro](https://support.deepl.com/hc/en-us/articles/360021183620-DeepL-API-Free-vs-DeepL-API-Pro) |
| formality          | See [Deepl API Reference](https://developers.deepl.com/docs/api-reference/translate/openapi-spec-for-text-translation)                                         |
| ignoreTags         | See [Deepl API Reference](https://developers.deepl.com/docs/api-reference/translate/openapi-spec-for-text-translation)                                         |
| splitSentences     | See [Deepl API Reference](https://developers.deepl.com/docs/api-reference/translate/openapi-spec-for-text-translation)                                         |
| preserveFormatting | See [Deepl API Reference](https://developers.deepl.com/docs/api-reference/translate/openapi-spec-for-text-translation)                                         |
| nonSplittingTags   | See [Deepl API Reference](https://developers.deepl.com/docs/api-reference/translate/openapi-spec-for-text-translation)                                         |
| outlineDetection   | See [Deepl API Reference](https://developers.deepl.com/docs/api-reference/translate/openapi-spec-for-text-translation)                                         |
| splittingTags      | See [Deepl API Reference](https://developers.deepl.com/docs/api-reference/translate/openapi-spec-for-text-translation)                                         |
| clearCache         | See [Caching](#Caching)                                                                                                                                        |
| translationMemory  | See [Translation memory](#translation-memory)                                                                                                                  |
| partialTranslation | See [Quota exceeded](#quota-exceeded)                                                                                                                          |
| quotaRetryInterval | See [Quota exceeded](#quota-exceeded)                                                                                                                          |

## Site Configuration Values

| Name                                             | Key                                   | Description                                                                                                                                                                                                                                                 |
|--------------------------------------------------|---------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| (default/fallback) Source Language               | default_deepl_source_language         | The source language DeepL will use to translate from. Can be disabled for each language. See languages.                                                                                                                                                     |
| (default/fallback) Allowed targets               | default_deepl_allowed_languages       | Add all allowed languages as alternate links. (clear the page cache to make this change take effect!)                                                                                                                                                       |
| Hreflang                                         | deepl_hreflang                        | Only this languages will be offered for translation. Can be changed for each language. See languages.                                                                                                                                                       |
| Exclude Elements                                 | deepl_exclude_elements_by_selector    | Exclude HTML elements from translation by CSS3 Selector (comma-separated!)                                                                                                                                                                                  |
| Split content                                    | deepl_split_content_by_selectors      | DeepL has a content-length limit per translation request so we need to split our html into parts. Specify parts of your HTML by a comma-separated list of CSS3 selectors which can be translated separately. e.g. "#page-header,#page-content,#page-footer" |
| Replace links                                    | deepl_replace_links                   | Add the language param "deepl" to all links?                                                                                                                                                                                                                |
| Skip links                                       | deepl_replace_links_attribute         | Yes/No                                                                                                                                                                                                                                                      |
| Translated by machine placeholder                | deepl_translated_by_machine           | You have the following placeholder: {source}, {target}, {originalLink}                                                                                                                                                                                      |
| Target for the Translated by machine placeholder | deepl_translated_by_machine_target    | Please specify an html element with an ID                                                                                                                                                                                                                   |
| Translate the Translated by machine placeholder  | deepl_translate_translated_by_machine | Yes/No                                                                                                                                                                                                                                                      |
| Recaptcha Protection                             | deepl_recaptcha                       | Enable recaptcha verification to allow access to translated content.                                                                                                                                                                                        |
| Recaptcha Verify Page                            | deepl_recaptcha_redirect_to_page      | PAge to redirect the user to verify their access via recaptcha. The configured page has to display the recaptcha verify plugin.                                                                                                                             |

## Menu Integration

The extension has a custom `\Werkraum\DeeplTranslate\DataProcessing\DeepLMenuProcessor` to provide the enabled DeepL translation targets. It provides the same values as the `\TYPO3\CMS\Frontend\DataProcessing\LanguageMenuProcessor`

```typo3_typoscript
dataProcessing {
  10 = Werkraum\DeeplTranslate\DataProcessing\DeepLMenuProcessor
  10 {
    as = menu
  }
}
```

```html
<html data-namespace-typo3-fluid="true"
      xmlns:f="http://typo3.org/ns/TYPO3/Fluid/ViewHelpers"
>
<nav class="nav languagenav text-uppercase notranslate">
    <f:for each="{menu}" as="item" iteration="iter">
        <a class="nav-link" href="{item.link}" hreflang="{item.hreflang}" rel="alternate nofollow" title="{item.title}">
            <span>{item.title}</span>
        </a>
    </f:for>
</nav>
</html>
```

## Caching

The extension has its own cache to ensure that translations are retained in the system even if the content of the pages changes. The service is not free of charge and should be used sparingly. Nevertheless, this cache can be checked and emptied:

![deepl_menu_clear_cache.png](Resources/Public/Images/deepl_menu_clear_cache.png)

### Translation memory

Since version 2.1 translations are also stored per paragraph, heading or list item (``translationMemory``, enabled by default):

* A text that appears on many pages, such as a menu item or a cookie banner, is translated and paid for once.
* When a page changes, the next request notices it and sends only the changed text to DeepL. No cache has to be cleared, ``clearCache`` is ignored.
* The first heading of a content element is sent to DeepL as context of its texts. It is not billed.

The memory needs two database tables. After an update, run *Admin Tools > Maintenance > Analyze Database Structure*; until then pages are translated as before.

Translations no page uses any more are removed by the command ``deepl:memory:cleanup``, by default those nobody requested for 90 days. Run it regularly, e.g. with the scheduler task *Execute console commands*:

```bash
vendor/bin/typo3 deepl:memory:cleanup --days=90
```

The cache overview in the Info module shows per target language how many translations the memory holds, the characters DeepL billed for them and the characters it saved since.

Changes in 2.1 that integrators may notice:

* ``BeforeTranslatingMainContentEvent`` is dispatched before the texts of the document processors are translated, no longer after.
* The cached translation of a page is stored together with a hash of the page it was made from. Translations cached before the update are kept.
* A page whose markup changes on every request, e.g. by a CSRF token, is put together from the memory on every request instead of being served from the cache. This costs no DeepL characters, but some milliseconds.

### Quota exceeded

When DeepL reports the character quota of the account as exceeded (HTTP 456), it is not asked to translate again for ``quotaRetryInterval`` seconds (default 3600). Clearing the DeepL cache asks it again at once, e.g. after the quota was raised.

Translations DeepL returned before a request failed are stored in the translation memory and not paid for twice.

With translation memory and ``partialTranslation`` (enabled by default), a page DeepL could translate only in part is served with the texts the memory holds and the rest in the source language. Typically that is a paragraph changed after the quota ran out. The page is cached for the retry interval only; the next request after it sends the missing texts to DeepL. Texts left in the source language are marked with its language for screen readers (WCAG 3.1.2): the element holding the text gets a ``lang`` attribute, other text is wrapped in ``<span lang="…">``. Text in a ``title``, an ``option`` or an attribute value is never wrapped. With ``partialTranslation`` disabled, or without translation memory, such a page is served untranslated, as before.

Without translation memory, a translation stays cached until it is cleared. Enable ``clearCache`` in the extension configuration to clear it on every page or content change.

A dedicated view in the InfoModule provides a detailed overview of all cached pages.

![deepl_info_module_cache_overview.png](Resources/Public/Images/deepl_info_module_cache_overview.png)

## Custom Translation Processing

You can customize and extend the translation process by implementing a custom DocumentProcessor with the Interface ``\Werkraum\DeeplTranslate\DocumentProcessor\DocumentProcessorInterface``.

Look into [ReplaceLinksProcessor.php](Classes/DocumentProcessor/Processor/ReplaceLinksProcessor.php) to see it in action.

## SEO and Bots

To save DeepL resources and avoid spamming the translation service, we use the following rules:

- search bots are excluded by default (otherwise they could use up your api translation volume)
- all fetched translations are stored in a separate cache (to further protect your api volume)

You should exclude all Urls with ``deepl`` from your robots.txt file. For example:

```
User-agent: *
Disallow: /*?deepl=/
Disallow: /*&deepl=/
```
