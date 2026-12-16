<!-- phil-dev source-sha256=3bb33b68cbb6c8f85ad92e11fffb022c5c9aa5a593f37652699251bc4c8335f3 -->
# Installation

```sh
composer require phil/timezone-display
```

Le paquet exige PHP 8.5 ou une version plus récente, avec l'extension `intl`.

Ses deux contrôleurs Stimulus sont dans `assets/`, déclarés par `assets/package.json` comme Symfony UX déclare les
siens : `local-time` et `browser-time-zone`, enregistrés sous `phil--timezone-display--local-time` et
`phil--timezone-display--browser-time-zone`. Ils exigent `@hotwired/stimulus` 3 et rien d'autre ; l'`Intl` du
navigateur se charge de la mise en forme.
