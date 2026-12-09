<!-- phil-dev source-sha256=b0325d47489d75bbe79ce9dea7e674295a1f3241d4ff20aecd4e69bd3f6f0def -->
# Installation

```sh
composer require phil/contact-sync symfony/http-client
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-dom`, `ext-libxml` et `ext-mbstring`. Il parle au
serveur par `Symfony\Contracts\HttpClient\HttpClientInterface` : toute implémentation convient, `symfony/http-client`
étant l'habituelle. Dans une application Symfony, passez le service `http_client`, ou un client restreint à lui.

L'application demande deux choses à la personne : l'adresse du carnet d'adresses, et un mot de passe d'application ou
un jeton. Les serveurs montrent l'adresse dans leurs réglages — Nextcloud sous *Contacts › Paramètres › Copier le
lien*, Fastmail sous *Réglages › Confidentialité et sécurité › Intégrations* — et donnent des mots de passe
d'application pour des clients comme celui-ci.
