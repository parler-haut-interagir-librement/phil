# Installation

```sh
composer require phil/wallet-passes
```

The package needs PHP 8.5 or later, with the curl, filter, mbstring, openssl and zip extensions. The curl extension must know
HTTP/2, which Apple's push service requires. The package has no configuration, no table and no route.

It also needs a certificate from Apple, an account at Google, or both: see [Certificates and accounts](accounts.md).
