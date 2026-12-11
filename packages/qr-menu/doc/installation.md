# Installation

```sh
composer require phil/qr-menu
```

The package needs PHP 8.5 or later, with the intl extension, which formats prices in the menu's locale, and mbstring
for the length of texts. It depends on `phil/money`, for exact prices, and `phil/qr-code`, for the codes.
