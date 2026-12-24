<!-- phil-dev source-sha256=79af89d98cfcc6ac2ae2f32ed9b376c3013f09f7fae71f12b217a5a97a5b7a4b -->
# Installation

```sh
composer require phil/dictionary
```

Le paquet demande PHP 8.5 ou une version plus récente, avec l'extension `intl`, qui compose les mots en Unicode NFC,
l'extension `mbstring`, qui replie leur casse, et l'extension `ctype`, qui lit les nombres des fichiers Hunspell.
