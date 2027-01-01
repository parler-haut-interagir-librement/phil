<!-- phil-dev source-sha256=b934f9d083642cf7ac30616d01c084c69cab52736182c284899756e2c3acd3e0 -->
# Installation

```sh
composer require phil/account-lifecycle
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-sodium`, et des implémentations de `psr/clock` —
`symfony/clock`, par exemple — et, pour entendre ses événements, de `psr/event-dispatcher`.

## Construire l'exécuteur

L'exécuteur prend la décision du cycle de vie, les ports de l'application, les jetons de maintien et une horloge :

```php
use Phil\AccountLifecycle\EraseMode;
use Phil\AccountLifecycle\ExemptTags;
use Phil\AccountLifecycle\KeepAliveTokens;
use Phil\AccountLifecycle\Lifecycle;
use Phil\AccountLifecycle\LifecyclePolicy;
use Phil\AccountLifecycle\LifecycleRunner;

$policy = new LifecyclePolicy(
    inactivity: new DateInterval('P2Y'),
    notice: new DateInterval('P60D'),
    reminders: [new DateInterval('P30D'), new DateInterval('P7D')],
    deactivateBefore: new DateInterval('P14D'),
    eraseMode: EraseMode::Delete,
    relationNotice: new DateInterval('P1Y'),
);

$runner = new LifecycleRunner(
    new Lifecycle($policy),
    $accounts,                                   // AccountSourceInterface
    $states,                                     // LifecycleStateStoreInterface
    $notices,                                    // NoticeSenderInterface
    $eraser,                                     // EraserInterface
    new KeepAliveTokens([$currentKey, $previousKey], 'my-application keep-alive'),
    $clock,                                      // Psr\Clock\ClockInterface
    $deactivator,                                // DeactivatorInterface, required when the policy deactivates
    [new ExemptTags('service', 'admin', 'paying')],
    $dispatcher,                                 // Psr\EventDispatcher\EventDispatcherInterface, optional
    $logger,                                     // Psr\Log\LoggerInterface, facultatif : les écouteurs en panne
);
```

Une politique qui désactive des comptes sans désactivateur est refusée par `InvalidPolicy` à la construction de
l'exécuteur.

## Clés

Chaque clé de maintien compte 32 octets ou plus, tirés d'une source sûre — `random_bytes(32)` — et se garde comme un
secret de l'application. La première clé signe ; les autres ne font que vérifier. Pour une rotation, mettez la
nouvelle clé en tête et gardez l'ancienne après elle aussi longtemps que le plus long préavis : chaque lien déjà
envoyé fonctionne encore.
