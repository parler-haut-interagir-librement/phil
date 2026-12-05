# Installation

```sh
composer require phil/suggested-edits
```

The package needs PHP 8.5 or later with `ext-mbstring`, `phil/text-diff`, `psr/clock`, `psr/event-dispatcher` and
`symfony/uid`.

## Building the service

`SuggestedEdits` takes a store, the application's policy and a PSR-20 clock, then, optionally, a PSR-14 event
dispatcher and the bounds:

```php
use Phil\SuggestedEdits\Limits;
use Phil\SuggestedEdits\SuggestedEdits;

$edits = new SuggestedEdits($store, $policy, $clock, $dispatcher, new Limits(pendingPerTarget: 10));
```

There is no default policy: the application writes the rule of who suggests and who reviews, so nothing is opened by
mistake. The service keeps nothing between calls, so one instance serves every request of a worker.
