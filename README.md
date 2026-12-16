# DeepL Translate Slim for TYPO3

Translate a whole TYPO3 website on demand with [DeepL](https://www.deepl.com/), without a second language tree. You keep one language in TYPO3, enable the DeepL target languages in the site configuration and add a language menu. A visitor who picks a language gets the page translated in the frontend, and the translation is stored so that every text is paid for once.

* **Demo and documentation (German):** [deepl.werkraum.net](https://deepl.werkraum.net/)
* **Extension key:** `wr_deepl_translate` · **Composer:** `werkraum/deepl-translate-slim`
* **Pro version:** glossary, reCAPTCHA protection, settings per site language and splitting of large pages, see [Slim and Pro](#slim-and-pro)

## Features

* **On demand:** a PSR-15 middleware translates the rendered page when a visitor requests it with `?deepl=<target>`. Nothing is translated in advance.
* **Translation memory:** every paragraph, heading and list item is stored with its translation. Text that appears on many pages, such as the menu, the footer or a cookie banner, is translated and paid for once.
* **No cache clearing:** a changed page is noticed on its next request, and only the changed text is sent to DeepL.
* **Quota exceeded:** the page stays translated with the texts the memory holds, DeepL is not asked again for an hour, and the rest is translated afterwards.
* **Accessible:** text left in the source language is marked with its `lang`.
* **Search engines and bots** get the original page and never cost DeepL characters.
* **Allowed targets only:** a target language that is not enabled for the site cannot be requested.
* **Backend:** cache overview with billed and saved characters, DeepL usage in the Reports module, cache clearing per page or for the whole site.

## Requirements

* TYPO3 13.4 LTS or 14
* PHP 8.2 or newer with the extensions `curl` and `dom`
* A DeepL API key, [DeepL API Free](https://www.deepl.com/pro-api) is enough to start

TYPO3 12 is supported by version 1.x, on the branch [`1.x`](https://github.com/werkraum/deepl-translate-slim/tree/1.x).

## Installation

1. Install the extension:

   ```bash
   composer require werkraum/deepl-translate-slim
   ```

2. Create the tables of the translation memory: *Analyze Database Structure* in the Maintenance module, or `vendor/bin/typo3 extension:setup`.
3. Enter your DeepL API key in *Settings > Extension Configuration > wr_deepl_translate* and select *Free* or *Pro* as API type.

   ![Extension configuration](Resources/Public/Images/deepl_extension_settings.png)

4. Enable the target languages in the site configuration, tab *DeepL*: select the source language and the *Allowed targets*. As long as no API key is entered, the tab only shows a notice that says where to enter it.
5. Add a [language menu](#language-menu) to your page template.
6. Exclude the translated URLs from search engines in your `robots.txt`, see [Search engines and bots](#search-engines-and-bots).
7. Add a scheduler task *Execute console commands* with `deepl:memory:cleanup`, see [Translation memory](#translation-memory).

A translated page is available at the URL of the original page with the parameter `deepl`, for example `https://example.com/about-us?deepl=EN-GB`.

## Configuration

### Extension configuration

*Settings > Extension Configuration > wr_deepl_translate*. The Settings and Maintenance modules are in the group *System* in TYPO3 14 and *Admin Tools* in TYPO3 13.

| Key                    | Default                         | Description                                                                                                                                                         |
|------------------------|---------------------------------|---------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `authenticationKey`    |                                 | Your [DeepL API key](https://support.deepl.com/hc/en-us/articles/360020695820-API-Key-for-DeepL-s-API).                                                             |
| `host`                 | `api-free.deepl.com`            | API type: Free or Pro, they have [different endpoints](https://support.deepl.com/hc/en-us/articles/360021183620-DeepL-API-Free-vs-DeepL-API-Pro).                 |
| `formality`            | `default`                       | Formality of the translation, for target languages that support it.                                                                                                |
| `translationMemory`    | `1`                             | Store translations per paragraph, heading and list item, see [Translation memory](#translation-memory).                                                           |
| `partialTranslation`   | `1`                             | Serve a page translated in part when DeepL fails for some of its text, see [Quota exceeded](#quota-exceeded).                                                      |
| `quotaRetryInterval`   | `3600`                          | Seconds DeepL is not asked again after it reported the quota as exceeded. Minimum 60.                                                                             |
| `collapseWhitespace`   | `1`                             | Reduce runs of whitespace in text before sending it, because DeepL bills whitespace. Disable it if your CSS uses `white-space: pre` outside of `pre` elements.   |
| `clearCache`           | `0`                             | Without translation memory only: clear the cached translations of a page whenever it or its content changes.                                                      |
| `tag_handling`         | `xml`                           | [DeepL parameters](https://developers.deepl.com/docs/api-reference/translate/openapi-spec-for-text-translation) for the handling of markup.                                                          |
| `tag_handling_version` | `v1`                            |                                                                                                                                                                     |
| `ignoreTags`           | `script,style,img,audio,video`  |                                                                                                                                                                     |
| `splitSentences`       | `nonewlines`                    |                                                                                                                                                                     |
| `preserveFormatting`   | `0`                             |                                                                                                                                                                     |
| `nonSplittingTags`     |                                 |                                                                                                                                                                     |
| `outlineDetection`     | `1`                             |                                                                                                                                                                     |
| `splittingTags`        |                                 |                                                                                                                                                                     |

### Site configuration

*Site Management > Sites > your site > tab DeepL*

| Setting                                         | Key                                     | Default                 | Description                                                                                                       |
|-------------------------------------------------|-----------------------------------------|-------------------------|-------------------------------------------------------------------------------------------------------------------|
| Source Language                                 | `default_deepl_source_language`         |                         | The site language DeepL translates from.                                                                          |
| Allowed targets                                 | `default_deepl_allowed_languages`       |                         | The DeepL target languages offered for translation. Other targets are refused.                                   |
| Hreflang                                        | `deepl_hreflang`                        | off                     | Add the allowed targets as alternate links (`hreflang`). Clear the page cache after changing it.                 |
| Exclude Elements                                | `deepl_exclude_elements_by_selector`    | `.notranslate`          | Comma-separated CSS selectors of elements that are not translated.                                               |
| Replace links                                   | `deepl_replace_links`                   | off                     | Add the parameter `deepl` to the links and forms of a translated page, so visitors stay in their language.       |
| Skip links                                      | `deepl_replace_links_attribute`         | `hreflang`              | Comma-separated attributes: links with one of them keep their URL, e.g. the language menu.                       |
| Translated by machine placeholder               | `deepl_translated_by_machine`           | a notice in English     | Notice shown on translated pages. Placeholders: `{source}`, `{target}`, `{originalLink}`.                        |
| Target for the Translated by machine placeholder| `deepl_translated_by_machine_target`    | `translated_by_machine` | ID of the HTML element the notice is inserted into.                                                               |
| Translate the Translated by machine placeholder | `deepl_translate_translated_by_machine` | on                      | Translate the notice into the target language.                                                                    |
| Split content                                   | `deepl_split_content_by_selectors`      |                         | Pro: translate large pages in parts, given as comma-separated CSS selectors.                                     |
| Recaptcha Protection                            | `deepl_recaptcha`                       |                         | Pro: ask visitors to pass reCAPTCHA before a translation is served.                                              |
| Recaptcha Verify Page                           | `deepl_recaptcha_redirect_to_page`      |                         | Pro: page with the reCAPTCHA plugin that visitors are sent to.                                                    |

With the Pro version, source language and allowed targets can also be set per site language.

## Language menu

Include the static TypoScript *[wr_deepl_translate] Base* and render `lib.deepLMenu`, or use the data processor in your own template. `DeepLMenuProcessor` provides the allowed targets with the same keys as TYPO3's `LanguageMenuProcessor`:

```typo3_typoscript
dataProcessing {
  10 = Werkraum\DeeplTranslate\DataProcessing\DeepLMenuProcessor
  10 {
    as = menu
  }
}
```

```html
<nav class="notranslate">
    <f:for each="{menu}" as="item">
        <a href="{item.link}" hreflang="{item.hreflang}" rel="alternate nofollow">{item.title}</a>
    </f:for>
</nav>
```

Give the links an `hreflang` attribute and keep the menu out of the translation with `notranslate`, so that its URLs and language names stay as they are.

## Caching and costs

DeepL bills every translated character, so the extension keeps what it paid for.

### Translation memory

With `translationMemory` (default) a page is cut into paragraphs, headings and list items. Each of them is stored with its translation and reused on every page that contains it. Only text the memory does not know yet is sent to DeepL, in as few requests as possible. The first heading of a content element is sent along as context, which DeepL does not bill.

A translated page is also cached as a whole, together with a hash of the page it was made from. When the page changes, the next request notices it and translates it again from the memory: only the changed text costs. No cache has to be cleared, `clearCache` is ignored.

Translations no page uses any more are removed by a console command, by default those nobody requested for 90 days. Run it regularly, e.g. with the scheduler task *Execute console commands*:

```bash
vendor/bin/typo3 deepl:memory:cleanup --days=90
```

Without translation memory, a page is translated as a whole and stays cached until the cache is cleared.

### Quota exceeded

When DeepL reports the quota of the account as exceeded (HTTP 456):

* Translations DeepL returned before are stored, even when a later request for the same page fails. Nothing is paid twice.
* DeepL is not asked to translate again for `quotaRetryInterval` seconds. Clearing the DeepL cache asks it again at once, e.g. after the quota was raised.
* With `partialTranslation` (default) and the translation memory, the page is served with the texts the memory holds and the rest in the source language, typically a paragraph changed after the quota ran out. The page is renewed on the first request after the retry interval. Untranslated text is marked with the source language for screen readers ([WCAG 3.1.2](https://www.w3.org/WAI/WCAG22/Understanding/language-of-parts.html)): its element gets a `lang` attribute, other text a `<span lang="…">`.
* With `partialTranslation` disabled, or without translation memory, the page is served untranslated.

### Backend

The module *Deepl Cache Overview*, in *Content > Status* in TYPO3 14 and *Web > Info* in TYPO3 13, shows the cached translations per page and, per target language, how many translations the memory holds, the characters DeepL billed for them and the characters saved since. The Reports module shows the usage of your DeepL account.

![Deepl Cache Overview](Resources/Public/Images/deepl_info_module_cache_overview.png)

The cached translations can be cleared for all pages from the cache menu in the top bar, for one page with the DeepL button in the module header, or on the command line:

```bash
vendor/bin/typo3 deepl:cache:flush 12,34
```

![Clear the DeepL cache](Resources/Public/Images/deepl_menu_clear_cache.png)

## Search engines and bots

Machine translations are meant for visitors, not for the search index. Requests from bots and crawlers are never translated: they get the original page and cost no DeepL characters. Exclude the translated URLs in your `robots.txt`:

```
User-agent: *
Disallow: /*?deepl=
Disallow: /*&deepl=
```

## Extending the translation

Events in `Werkraum\DeeplTranslate\Middleware\Event`:

| Event                                    | Use it to                                                                    |
|------------------------------------------|------------------------------------------------------------------------------|
| `IsTranslationAllowedEvent`              | Decide per request whether the page is translated. Bot detection uses it.   |
| `BeforeTranslatingMainContentEvent`      | Change the HTML before it is sent to DeepL.                                  |
| `UpdateDeeplTranslationParamsEvent`      | Change the parameters of the DeepL request, e.g. a glossary.                |
| `CacheIdentifierEvent`                   | Add to the cache identifier when a page varies by context.                  |
| `BeforeSettingTranslationIntoCacheEvent` | Change the translation before it is cached and served.                      |

Translation memory and statistics:

| Event (`Werkraum\DeeplTranslate\Translation\Event`) | Use it to |
|--------------------------------------------------------|-----------|
| `SegmentsTranslatedEvent`                              | Record what a translation run cost. |

It carries `pageId`, `sourceLanguage`, `targetLanguage`, `billedSegments` and `billedCharacters` (what DeepL translated and billed in this run), `reusedSegments` and `reusedCharacters` (taken from the translation memory, always 0 without it) and `timestamp` (start of the run). Characters are counted like DeepL bills them: text without tags and ignored elements, whitespace included; with translation memory each text block counts once per page. The event also fires when a run fails halfway, with what was translated until then. It does not fire when a page is served from the translation cache, or when nothing was translated or reused.

Document processors work on the HTML document before and after the translation. Implement `Werkraum\DeeplTranslate\DocumentProcessor\DocumentProcessorInterface`; [ReplaceLinksProcessor](Classes/DocumentProcessor/Processor/ReplaceLinksProcessor.php) is an example.

## Slim and Pro

Slim is free and contains the complete translation with translation memory, caching and the backend modules. [DeepL Translate Pro](https://deepl.werkraum.net/slim-vs-pro) adds:

* a glossary maintained in the TYPO3 backend
* reCAPTCHA protection of your DeepL quota against scrapers
* source language and targets per site language
* splitting of large pages and translation of `title` attributes

## Support and license

Questions, bugs and ideas: [GitHub issues](https://github.com/werkraum/deepl-translate-slim/issues). For help with setup or the Pro version contact [werkraum Digitalmanufaktur](https://werkraum.net/).

Licensed under the GNU General Public License, version 2 or later, see [LICENSE.txt](LICENSE.txt).
