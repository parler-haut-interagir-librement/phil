<!-- phil-dev source-sha256=e794ff53981e740e88f6c1e965e19195b9c920fca2a6f7a70b4019e32f8b9123 -->
# Installation

```sh
composer require phil/search-console symfony/http-client
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-ctype`, `ext-json`, `ext-mbstring`, `ext-openssl`, qui
signe les assertions d'un compte de service, et `ext-sodium`. Il lit par `phil/safe-http`, sur le client HTTP de
Symfony ; dans une application Symfony, passez le service `http_client` comme transport d'un `SafeHttpClient`.

Le propriétaire du site donne à l'application l'une de deux choses :

- **un compte de service** : dans la console de Google Cloud, créez un compte de service, ajoutez-lui une clé JSON, et
  activez l'API de Google Search Console dans son projet ; puis, dans Search Console, ajoutez l'adresse du compte comme
  utilisateur de chaque propriété, avec la permission restreinte, qui suffit pour lire ;
- **son consentement** : le client OAuth de l'application, une application Web dans la console de Google Cloud, envoie
  la personne à l'écran de consentement de Google avec la portée `https://www.googleapis.com/auth/webmasters.readonly`
  et l'accès hors ligne ; le jeton d'actualisation que Google donne alors est ce dont le paquet a besoin. L'écran de
  consentement lui-même revient à l'application.

[Autorisation](authorization.md) dit comment passer l'un ou l'autre au paquet.
