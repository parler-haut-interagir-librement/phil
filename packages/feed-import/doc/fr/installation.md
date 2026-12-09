<!-- phil-dev source-sha256=6dcee56b2bab8f1bf9a156c1a803dfe8efbff3a84ee3843ca0d49d8d04c72b08 -->
# Installation

```sh
composer require phil/feed-import
```

Le paquet exige PHP 8.5 ou une version plus récente, avec les extensions `dom`, `filter`, `libxml` et `mbstring`, et son
extension URI, que PHP 8.5 a toujours. Il requiert :

- `phil/safe-http`, qui lit les fils et les pages : aucun réseau privé, chaque redirection vérifiée, le temps et les
  octets bornés ;
- `phil/markup`, dont le `HtmlPurifier` rend le HTML des entrées sûr à afficher ;
- `phil/url`, qui vérifie chaque adresse ;
- `psr/clock`, pour l'horloge que lit l'importateur, et `symfony/http-client-contracts`, pour le client qu'on peut donner
  à un lecteur de fils.

`HttpFeedFetcher::create()` et `FeedLocator::create()` construisent leur propre client avec `symfony/http-client` quand
on ne leur en donne aucun : requérez-le dans l'application, comme une application Symfony le fait déjà.
