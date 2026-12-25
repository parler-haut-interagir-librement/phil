# Installation

```sh
composer require phil/credits
```

The package needs PHP 8.5 or later, with the JSON, mbstring and URI extensions. It brings `phil/creation-disclosure`
and `symfony/polyfill-intl-normalizer`; the intl extension, when it is there, does the work of the second faster.

It has no service, table nor route. The other packages are optional:

| Package | For |
|---|---|
| `phil/epub` | The creators and contributors of an EPUB 3 book |
| `phil/paged-media` | The author in the information of a PDF |
| `phil/structured-data` | The JSON-LD of the page of the work |
| `phil/translation-bundle` | The translators of a document |
