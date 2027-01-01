# phil/account-lifecycle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/account-lifecycle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/account-lifecycle)

**Warn inactive accounts, then delete them after a fair notice: two years and sixty days by default, reminders, a
one-click keep-alive link, exemptions.**

phil/account-lifecycle keeps an application from holding accounts nobody uses. An account inactive for the time the
**policy** sets — two years by default — is **warned**; it is **erased** at the end of its **notice** — sixty days by
default —, counted from the warning that really went out, never from the moment it was due: a late run takes nothing
from the notice. Up to 8 **reminders** go out before the erasure, the farthest first — thirty and seven days before
by default; reminders a run missed are skipped for the closest. The policy may **deactivate** the account some time
before the erasure.

Activity counts in the broad sense — a sign-in, an API call, a purchase —, as the application's source of accounts
reads it. Any activity after the warning, a **keep-alive link** followed, an **exemption** that starts or a relation
taken up again brings the account back, even past its erasure date, as long as the erasure has not started. The
keep-alive link works in one click, without signing in: its token is an HMAC bound to the account and to the second
of its warning, under keys that rotate, and a link followed twice keeps the account once.

Safe by default: the erasure **deletes** the account unless the policy asks the eraser to anonymize it, and the package
never calls the result anonymized — that depends on the documented process of the application. Service accounts,
administrators and paying accounts are kept out by exemption rules; a child and its guardians share their activity — an
active guardian keeps the child, an active child keeps its guardians —, and each follows the lifecycle with the full
notice once the other side goes inactive or is gone. An account no notice can reach goes its way **silently**, unless a
relation ended — then it is warned all the same, after a longer notice when the policy sets one. Each action happens
before its state is saved, at the revision it was read: a failure repeats the action on the next run, it never skips it.

It is a plain PHP library on `ext-sodium`, `psr/clock`, `psr/event-dispatcher` and `psr/log`. The application plugs in its
accounts, its notices, its erasers — those of `phil/privacy-bundle`, for instance — and its deactivation through
ports.

## Status

| Part | State |
|---|---|
| Policy: inactivity, notice, up to 8 reminders, optional deactivation, erase mode, longer notice after a relation | Implemented and tested |
| Pure decision: notice from the real warning, missed reminders skipped, reactivation until the erasure | Implemented and tested |
| Silent accounts without a verified contact, warned all the same after the end of a relation | Implemented and tested |
| Runner: due states then inactive accounts by pages of 100, bounded, each account once, a report | Implemented and tested |
| Action before the state, saved at the revision read; a failure is replayed, never skipped | Implemented and tested |
| Keep-alive tokens: HMAC-SHA-256 under a context, rotating keys verified in constant time, 395 characters at most | Implemented and tested |
| Ports for accounts, states, notices, erasure, deactivation and exemptions; in-memory state store | Implemented and tested |
| Activity shared between a child's account and its guardians' (`SharedGuardianActivity`) | Implemented and tested |
| PSR-14 events with identifiers only | Implemented and tested |
| A Doctrine store, a Symfony bundle (command, scheduled task, keep-alive route, notice templates) | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the runner. |
| [The lifecycle](doc/lifecycle.md) | The policy, the decision, the runner, the keep-alive link, the events. |
| [Extension points](doc/extension-points.md) | The ports an application implements, and what each must guarantee. |
| [Testing](doc/testing.md) | The package's tests, fuzz target and benchmark, and how to test code that uses it. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/account-lifecycle
```

```php
use Phil\AccountLifecycle\ExemptTags;
use Phil\AccountLifecycle\InMemoryLifecycleStateStore;
use Phil\AccountLifecycle\KeepAliveTokens;
use Phil\AccountLifecycle\Lifecycle;
use Phil\AccountLifecycle\LifecyclePolicy;
use Phil\AccountLifecycle\LifecycleRunner;
use Symfony\Component\Clock\NativeClock;

$runner = new LifecycleRunner(
    new Lifecycle(new LifecyclePolicy()),   // two years, then sixty days' notice, reminders at 30 and 7 days
    $accounts,                              // your AccountSourceInterface
    new InMemoryLifecycleStateStore(),
    $notices,                               // your NoticeSenderInterface
    $eraser,                                // your EraserInterface
    new KeepAliveTokens([$signingKey]),     // 32 bytes or more
    new NativeClock(),
    exemptions: [new ExemptTags('service', 'admin', 'paying')],
);

$report = $runner->run();                   // from a scheduled task
$runner->process($accountId);               // after a sign-in
$runner->keepAlive($token);                 // from the keep-alive page, on POST
```

## Requirements

PHP 8.5 or later with `ext-sodium`, `psr/clock`, `psr/event-dispatcher` and `psr/log`.

`phil/ddd` 0.1, without a framework, gives the errors of the domain the `DomainError` an application catches them by,
and the events their `DomainEvent`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
