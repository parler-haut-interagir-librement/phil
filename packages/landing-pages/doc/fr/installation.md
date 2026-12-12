<!-- phil-dev source-sha256=3b3d925478515f8ce6b3a291b1999d562ec742de7cbe5a85f2e74bc276ff6db6 -->
# Installation

```sh
composer require phil/landing-pages
```

Le paquet demande PHP 8.5 ou une version plus récente et, pour `LandingPageResolver`, une horloge PSR-20 comme celle
de `symfony/clock`. Pour montrer les formulaires du site dans une section formulaire, donnez au rendu un
`FormEmbedder`, par exemple un qui rend un formulaire de `phil/forms-bundle`.
