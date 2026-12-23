# Installation

```sh
composer require phil/dictionary
```

The package needs PHP 8.5 or later, with the `intl` extension, which composes words to Unicode NFC, the `mbstring`
extension, which folds their case, and the `ctype` extension, which reads the counts of Hunspell files.
