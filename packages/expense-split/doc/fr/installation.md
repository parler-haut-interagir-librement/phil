<!-- phil-dev source-sha256=e9ef038f5914270ce30b512826a53993286bebb5a569b8f616f60de70e73d953 -->
# Installation

```sh
composer require phil/expense-split
```

Le paquet demande PHP 8.5 ou une version plus récente, avec l'extension mbstring pour la longueur des textes, et
sodium pour les liens secrets. Il dépend de `phil/money`, dont les montants entiers ne perdent jamais un cent.
