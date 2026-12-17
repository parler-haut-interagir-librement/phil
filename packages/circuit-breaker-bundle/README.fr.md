<!-- phil-dev source-sha256=7f434d15d2c848383fcda0ca0b9a8b3b246a1ac2a26a20da70839c58b86f8eab -->
# phil/circuit-breaker-bundle

**Des circuits déclarés en configuration, leurs états partagés par les workers, et des clients HTTP derrière leurs
circuits.**

phil/circuit-breaker-bundle apporte `phil/circuit-breaker` à une application Symfony. Les circuits sont déclarés dans la
configuration `phil_circuit_breaker`, une politique par clé — un client HTTP, ou une destination comme un point de
terminaison de webhook — et vérifiés à la construction du conteneur. Leurs états vivent dans un pool de cache PSR-6
partagé par les *workers*, de sorte qu'un circuit ouvert dans l'un l'est dans tous, ou dans un stockage propre à
l'application ; en production, un pool qui reste sur chaque serveur est refusé, sauf si l'application dit qu'elle
tourne sur un seul. Un circuit doté de `http_client` place ce client derrière lui : tant que le circuit est ouvert, une
requête est refusée avant de partir, et ses réponses sont comptées — une erreur serveur ou une erreur de transport comme
un échec, tout le reste comme un succès.

Il s'adresse à toute application Symfony qui appelle des tiers qu'elle ne contrôle pas : un fournisseur de paiement, les
partenaires qu'atteignent ses webhooks, une API de géocodage. Un opérateur force l'ouverture d'un circuit par n'importe
quel service qui implémente `CircuitOverride`, étiqueté par l'autoconfiguration ; `phil/feature-flags-bundle` en fournit
un qui lit un indicateur par circuit. Le profileur montre l'état de chaque circuit à la fin de la requête.

Il repose sur les composants que Symfony fournit déjà : Config et DependencyInjection pour la configuration,
Cache pour le stockage, HttpClient pour les clients décorés, HttpKernel pour le profileur.

## État

| Partie | État |
|---|---|
| Circuits issus de la configuration, chacun vérifié à la construction | Implémenté et testé |
| États dans un pool de cache PSR-6, ou dans un stockage propre à l'application | Implémenté et testé |
| Un pool local à chaque serveur refusé en production, sauf avec `single_server` | Implémenté et testé |
| Un client HTTP derrière son circuit, par client ou par destination | Implémenté et testé |
| Forçages étiquetés et interrogés ensemble, autoconfigurés | Implémenté et testé |
| Un panneau du profileur pour les circuits | Implémenté, son collecteur testé |
| Commandes de console pour inspecter ou réinitialiser un circuit | Pas commencé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, le pool de cache, la mise à niveau depuis la 0.1. |
| [Configuration](doc/fr/configuration.md) | Chaque clé de `phil_circuit_breaker`, et les erreurs d'un circuit mal formé. |
| [Clients HTTP](doc/fr/http-clients.md) | Un client derrière son circuit : ce qui est refusé, ce qui compte comme un échec. |
| [Les changements des circuits](doc/fr/changes.md) | Chaque changement distribué en événement, journalisé, et lu par le contrôle de santé de `phil/monitoring-bundle`. |
| [Points d'extension](doc/fr/extension-points.md) | Le stockage des états, les forçages, le paramètre des clés de circuit. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester une application dotée de circuits. |
| [Référence](doc/fr/reference.md) | Chaque classe, service, étiquette, paramètre et gabarit du bundle. |

## Démarrage rapide

```sh
composer require phil/circuit-breaker-bundle
```

```yaml
# config/packages/phil_circuit_breaker.yaml
phil_circuit_breaker:
    circuits:
        http.payments:
            failure_rate_percent: 50
            minimum_calls: 10
            window_seconds: 60
            open_seconds: 30
            http_client: payments.client
```

```php
use Phil\CircuitBreakerBundle\Infrastructure\HttpClient\Exception\CircuitOpen;

try {
    $response = $paymentsClient->request('POST', '/charges', ['json' => $charge]);
} catch (CircuitOpen) {
    // the circuit is open: the request was not sent
}
```

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2.2 ou plus récent, `phil/circuit-breaker` et `phil/rate-limit`. `psr/cache` pour le
stockage par défaut, `symfony/http-client` pour les clients derrière leurs circuits, `symfony/web-profiler-bundle` pour
le panneau — chacun seulement s'il est utilisé.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et le
[code de conduite](CODE_OF_CONDUCT.md). Signalez une vulnérabilité en privé, comme l'explique la [politique de
sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
