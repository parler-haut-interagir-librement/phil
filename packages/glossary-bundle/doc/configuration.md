# Configuration

Every option, with its default:

```yaml
# config/packages/phil_glossary.yaml
phil_glossary:
    # Where the terms are kept: "doctrine", or "memory" for tests.
    store: doctrine
    # The Doctrine entity manager of the table.
    entity_manager: default
    # The start of the name of the table of the terms, followed by "_term".
    table_prefix: phil_glossary
    # The service, a TermSourceInterface, the entries are read from; the store when null.
    source: null
    # The glossary read when a call names none.
    default_glossary: default
    # The locale of Twig outside a request; the kernel's default locale when null.
    default_locale: null
    page:
        # The route of the glossary page; the terms are marked without a link when null.
        route: null
        # The route parameter that receives the locale, as "_locale".
        locale_parameter: null
        # The route parameter that receives the glossary key.
        glossary_parameter: null
        # Whether the addresses are absolute, for texts sent away from the site.
        absolute: false
    # The service, a TermUrlsInterface, that gives the address of each term, in place of the route.
    term_urls: null
    linking:
        # Whether only the first spelling of each term in a text is linked.
        first_only: true
        # The most links one text receives, 1 to 1000.
        max_links: 50
        # The longest text read, in bytes, 1 to 10,000,000; a longer one is left as it is.
        max_length: 1000000
        # More elements whose content is not linked.
        skip: []
    spelling:
        # More elements whose content is not corrected.
        skip: []
    cache:
        # The cache pool of the compiled glossaries; read and compiled on each request when null.
        pool: cache.app
        # How long a compiled glossary stays in the pool, in seconds.
        lifetime: 3600
```

## Notes

- **`table_prefix`** is 1 to 41 lowercase letters, digits or `_`, starting with a letter.
- **`default_glossary`** is a glossary key: a lowercase letter or digit, then up to 63 lowercase letters, digits, `-`
  or `_`.
- **`page.route`** receives the slug of the term as its fragment: the route `/{_locale}/glossary` with
  `locale_parameter: _locale` gives `/fr/glossary#isbn`. A parameter the route does not hold goes to the query string.
- **`linking.skip`** and **`spelling.skip`** add element names to the elements skipped by default — see
  [Linking](linking.md) and [Spellings to correct](spelling.md). A name is a letter followed by up to 31 letters,
  digits or `-`.
- **`linking.max_length`** also bounds the texts the spelling check reads.
- **`cache.pool`** keeps each glossary compiled: its entries and its matchers. A change made through `Terms` or
  through Doctrine deletes the glossary from the pool; a source of the application calls `Glossary::forget()` itself.
