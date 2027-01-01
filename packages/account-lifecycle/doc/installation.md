# Installation

```sh
composer require phil/account-lifecycle
```

The package needs PHP 8.5 or later with `ext-sodium`, and implementations of `psr/clock` — `symfony/clock`, for
instance — and, to hear its events, of `psr/event-dispatcher`.

## Building the runner

The runner takes the decision of the lifecycle, the application's ports, the keep-alive tokens and a clock:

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
    $logger,                                     // Psr\Log\LoggerInterface, optional: the listeners that fail
);
```

A policy that deactivates accounts without a deactivator is refused with `InvalidPolicy` when the runner is built.

## Keys

Each keep-alive key holds 32 bytes or more, from a secure source — `random_bytes(32)` — and is kept as a secret of
the application. The first key signs; the others only verify. To rotate, put the new key first and keep the old one
after it for as long as the longest notice, so every link already sent still works.
