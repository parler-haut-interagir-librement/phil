<!-- phil-dev source-sha256=17cd1eb52e9255553326bf08263f25acd3d20232c0266b763da5c38e1a9aa3fd -->
# Installation

```sh
composer require phil/credits
```

Le paquet exige PHP 8.5 ou une version plus récente, avec les extensions JSON, mbstring et URI. Il apporte
`phil/creation-disclosure` et `symfony/polyfill-intl-normalizer` ; l'extension intl, quand elle est là, fait plus vite le
travail du second.

Il n'a ni service, ni table, ni route. Les autres paquets sont facultatifs :

| Paquet | Pour |
|---|---|
| `phil/epub` | Les créateurs et les contributeurs d'un livre EPUB 3 |
| `phil/paged-media` | L'auteur dans les informations d'un PDF |
| `phil/structured-data` | Le JSON-LD de la page de l'œuvre |
| `phil/translation-bundle` | Les traducteurs d'un document |
