<!-- phil-dev source-sha256=12452b9746c6ac03c83218834d4cb29acd4be7b94da651a1dc71c227eed95367 -->
# Installation

```sh
composer require phil/matchmaking-bundle
```

Puis enregistrez le bundle dans `config/bundles.php` :

```php
Phil\MatchmakingBundle\PhilMatchmakingBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent, Symfony 8.2.2 ou plus récent, Doctrine DBAL 4.6 ou plus récent, et
l'extension `mbstring`. Avec le magasin `doctrine` et `doctrine/orm` installé, les quatre tables rejoignent le schéma
des migrations.

## Les services que l'application donne

| Service | Ce qu'il donne |
|---|---|
| `Phil\Listings\Contract\BlockList` | Si l'un de deux membres a bloqué l'autre. |
| `Phil\Listings\Contract\MemberAges` | L'âge d'un membre en années révolues, ou null s'il est inconnu. |
| `Phil\MatchmakingBundle\Domain\Contract\PartnerListings` | Le magasin des recherches de partenaires, quand `store` vaut `service`. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseRecords` | Le magasin des traces des réponses, quand `store` vaut `service`. |
| `Phil\Listings\Contract\ResponseStore` | Le magasin des réponses, quand `store` vaut `service`. |
| `Phil\MatchmakingBundle\Domain\Contract\ContactExchanges` | Le magasin des échanges de contacts, quand `store` vaut `service`. |
| `doctrine.dbal.<connection>_connection` | La connexion Doctrine DBAL des tables, quand `store` vaut `doctrine`. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseTimeOptIns` | Quels membres montrent leur temps de réponse, quand `response_time` vaut `true`. |
| `Phil\GuardianConsent\GuardianConsent` | Les consentements de `phil/guardian-consent`, quand `participation` vaut `guardian_consent`. |
| `Psr\Clock\ClockInterface` et `Psr\EventDispatcher\EventDispatcherInterface` | L'horloge et le répartiteur, que FrameworkBundle enregistre. |

Planifiez `phil:matchmaking:sweep`, avec un verrou pour que deux passages ne se chevauchent jamais : une fois l'heure
suffit, et laisse échoir une candidature au plus une heure après son délai.
