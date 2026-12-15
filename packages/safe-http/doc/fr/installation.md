<!-- phil-dev source-sha256=dc74f012ded4add56a2a65bb4478193e904263b2955decff001061c9d2f4ae56 -->
# Installation

```sh
composer require phil/safe-http
```

| Paquet | Version | Sert à |
|---|---|---|
| PHP | 8.5 ou plus récent, avec les extensions mbstring et URI | Les messages des exceptions, la résolution des redirections |
| `phil/url` | ^0.1.6 | Les adresses |
| `symfony/clock` | ^8.2 | Les attentes entre deux essais, et la date d'un `Retry-After` |
| `symfony/http-client`, `symfony/http-client-contracts` | ^8.2, ^3.6 | Le transport et `NoPrivateNetworkHttpClient` |
| `symfony/http-foundation` | ^8.2 | `IpUtils`, les plages privées |
| `symfony/service-contracts` | ^3.6 | `ResetInterface` |

Dans une application Symfony, enregistrez un client par usage, chacun avec ses limites, et étiquetez-le `kernel.reset`
avec la méthode `reset` :

```php
$services->set('app.feed_client', SafeHttpClient::class)
    ->args([null, inline_service(Limits::class)->args([5.0, 20.0, 4_194_304, 3, 'ExampleBot/1.0 (+https://example.com/bot)'])])
    ->tag('kernel.reset', ['method' => 'reset']);
```

Avec `null`, le client construit son propre transport, qui ne porte aucun identifiant. Un transport passé à sa place ne
doit pas en porter non plus : le `http_client` de l’application, ou un client délimité, peut poser un `Authorization`,
un `Cookie` ou une autre clé sur chaque requête. `SafeHttpClient` garde les en-têtes de la requête, ainsi que
l’`Authorization`, le `Cookie`, `auth_basic`, `auth_bearer` et `auth_ntlm` que le transport pose par défaut, sur
l’origine de la première adresse, mais il ne peut connaître les autres en-têtes d’un transport : ceux-là iraient à chaque
hôte lu.

Chaque hôte est résolu par un `HostResolver`, dans la durée totale de la lecture, et son adresse est vérifiée puis
épinglée pour la connexion. `SystemResolver`, par défaut, interroge le système, que PHP ne peut interrompre : bornez-le
par les options du système (`options timeout:1 attempts:2` dans `resolv.conf`), ou passez un résolveur qui s’arrête au
délai qu’il reçoit. Une résolution qui épuise la durée totale met fin à la lecture avant toute connexion.
