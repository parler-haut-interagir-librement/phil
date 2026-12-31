<!-- phil-dev source-sha256=310a0d080bc15b6b94fe1228c2d18ac20f3d502e531d410db23fe09ee97299a2 -->
# Installation

```sh
composer require phil/wallet-passes
```

Le paquet exige PHP 8.5 ou une version plus récente, avec les extensions curl, filter, mbstring, openssl et zip. L'extension
curl doit connaître HTTP/2, que le service de notification d'Apple exige. Le paquet n'a ni configuration, ni table, ni
route.

Il faut aussi un certificat d'Apple, un compte chez Google, ou les deux : voir [Certificats et comptes](accounts.md).
