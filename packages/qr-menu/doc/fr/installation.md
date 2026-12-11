<!-- phil-dev source-sha256=36e5099c044bab04765ea48c9107fccf69f2ae8e276466fa69eed5e91e00294a -->
# Installation

```sh
composer require phil/qr-menu
```

Le paquet demande PHP 8.5 ou une version plus récente, avec l'extension intl, qui met les prix en forme selon la
locale du menu, et mbstring pour la longueur des textes. Il dépend de `phil/money`, pour des prix exacts, et de
`phil/qr-code`, pour les codes.
