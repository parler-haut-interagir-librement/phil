<!-- phil-dev source-sha256=97525f249366a9a04bc47b6abb5691e69f5f18c989d588ba74ed0eb95b498fe3 -->
# Configuration

Chaque option, avec sa valeur par défaut :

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

- **`table_prefix`** compte de 1 à 41 lettres minuscules, chiffres ou `_`, et commence par une lettre.
- **`default_glossary`** est une clé de glossaire : une lettre minuscule ou un chiffre, puis jusqu'à 63 lettres
  minuscules, chiffres, `-` ou `_`.
- **`page.route`** reçoit le slug du terme comme fragment : la route `/{_locale}/glossary` avec
  `locale_parameter: _locale` donne `/fr/glossary#isbn`. Un paramètre que la route ne tient pas va dans la chaîne de
  requête.
- **`linking.skip`** et **`spelling.skip`** ajoutent des noms d'éléments à ceux ignorés par défaut — voir
  [Liaison](linking.md) et [Graphies à corriger](spelling.md). Un nom est une lettre suivie de jusqu'à 31 lettres,
  chiffres ou `-`.
- **`linking.max_length`** borne aussi les textes que lit la vérification des graphies.
- **`cache.pool`** garde chaque glossaire compilé : ses entrées et ses comparateurs. Un changement fait par `Terms` ou
  par Doctrine retire le glossaire du pool ; une source de l'application appelle elle-même `Glossary::forget()`.
