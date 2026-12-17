# Installation

```sh
composer require phil/matchmaking-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\MatchmakingBundle\PhilMatchmakingBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2.2 or later, Doctrine DBAL 4.6 or later, and the `mbstring` extension.
With the `doctrine` store and `doctrine/orm` installed, the four tables join the schema of the migrations.

## The services the application gives

| Service | What it gives |
|---|---|
| `Phil\Listings\Contract\BlockList` | Whether one of two members blocked the other. |
| `Phil\Listings\Contract\MemberAges` | A member's age in whole years, or null when unknown. |
| `Phil\MatchmakingBundle\Domain\Contract\PartnerListings` | The store of the searches for partners, when `store` is `service`. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseRecords` | The store of the records of the responses, when `store` is `service`. |
| `Phil\Listings\Contract\ResponseStore` | The store of the responses, when `store` is `service`. |
| `Phil\MatchmakingBundle\Domain\Contract\ContactExchanges` | The store of the exchanges of contacts, when `store` is `service`. |
| `doctrine.dbal.<connection>_connection` | The Doctrine DBAL connection of the tables, when `store` is `doctrine`. |
| `Phil\MatchmakingBundle\Domain\Contract\ResponseTimeOptIns` | Which members show their response time, when `response_time` is `true`. |
| `Phil\GuardianConsent\GuardianConsent` | The consents of `phil/guardian-consent`, when `participation` is `guardian_consent`. |
| `Psr\Clock\ClockInterface` and `Psr\EventDispatcher\EventDispatcherInterface` | The clock and the dispatcher, which FrameworkBundle registers. |

Schedule `phil:matchmaking:sweep`, with a lock so that two runs never overlap: once an hour is enough, and lets an
application lapse at most an hour past its deadline.
