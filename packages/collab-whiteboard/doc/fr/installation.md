<!-- phil-dev source-sha256=70d9798234278a982975b57072de90d44617fa405cda363682947a8bf7cb7dd6 -->
# Installation

```sh
composer require phil/collab-whiteboard
```

Le paquet demande PHP 8.5 ou une version plus récente, avec les extensions dom et libxml pour l'export SVG, et
l'extension sodium, livrée avec PHP, pour les identifiants neufs. Il dépend de `phil/json-canvas`, le format des
tableaux, et de `phil/svg-sanitizer`, par lequel passe chaque export SVG.

Pour envoyer les changements aux participants par un hub Mercure, installez aussi `symfony/mercure` et construisez un
`MercureWhiteboardUpdates` sur son hub :

```sh
composer require symfony/mercure
```

L'application garde les tableaux : elle implémente `WhiteboardStore` sur sa base de données, ou emploie
`InMemoryWhiteboardStore` pour des tableaux qui n'ont pas à survivre au processus.
