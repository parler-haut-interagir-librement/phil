# Installation

```sh
composer require phil/fraud-signals
```

The package needs PHP 8.5 or later with `ext-filter` and `ext-mbstring`, `psr/clock` and `psr/log`.

## Building the service

`FraudAssessor` takes the signals, a `Policy` and, optionally, a PSR-3 logger for the warnings of observation. The
velocity signals take a `Digester`, built on a secret of at least 32 bytes that the application keeps among its
secrets, and a counter store. Start with the policy observing, read the warnings and the reviews for a while, then
enforce:

```php
$digester = new Digester($secret);
$counters = new InMemoryCounterStore($clock);

$assessor = new FraudAssessor([
    new CountryMismatch(CountrySource::Billing, CountrySource::Shipping, 25),
    new CountryMismatch(CountrySource::Card, CountrySource::Billing, 25),
    new CardAttempts(4, 40),
    new Velocity(VelocityKey::ShippingAddress, $digester, $counters, 3, 86_400, 30),
    new Velocity(VelocityKey::IpNetwork, $digester, $counters, 10, 3_600, 20),
    new ListedIp('tor', IpRangeList::fromText($torExitNodes), 10),
    new ListedEmailDomain('disposable', DomainList::fromText($disposableDomains), 30),
], Policy::of(review: 30, hold: 70, observe: true), $logger);
```

`InMemoryCounterStore` counts within one process: for tests, scripts and an application that runs one. An application
that runs several servers or workers implements `Contract\CounterStoreInterface` on a shared store. The assessor and
the signals keep nothing between calls but these counters, so one instance serves every request of a worker; read the
lists once per worker, not once per request.

## Assessing

Build the submission when the order is placed or the sign-up sent, and act on the decision:

```php
$assessment = $assessor->assess(Submission::signUp(
    email: $form->email,
    ip: $request->getClientIp(),
    declaredCountry: $form->country,
    ipCountry: $geolocation->countryOf($request->getClientIp()),
));

match ($assessment->decision) {
    Decision::Accept => $accounts->activate($account),
    Decision::Review => $accounts->activateAndFlag($account, $assessment->reasons()),
    Decision::Hold => $accounts->holdForReview($account, $assessment->reasons()),
};
```

The assessment holds no fact of the submission: its findings, reasons and scores may be stored beside the order for the
person who reviews it.
