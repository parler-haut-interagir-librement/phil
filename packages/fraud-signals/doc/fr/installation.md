<!-- phil-dev source-sha256=88d152bdf4be16e64f80bf5631230db0c7230500de5dc1f8d030043f4004c121 -->
# Installation

```sh
composer require phil/fraud-signals
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-filter` et `ext-mbstring`, `psr/clock` et `psr/log`.

## Construire le service

`FraudAssessor` prend les signaux, une `Policy` et, au besoin, un journal PSR-3 pour les avertissements de
l'observation. Les signaux de vélocité prennent un `Digester`, construit sur un secret d'au moins 32 octets que
l'application garde parmi ses secrets, et un magasin de compteurs. Commencez avec la politique en observation, lisez les
avertissements et les revues un temps, puis appliquez :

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

`InMemoryCounterStore` compte dans un seul processus : pour les tests, les scripts et une application qui n'en fait
tourner qu'un. Une application à plusieurs serveurs ou workers implémente `Contract\CounterStoreInterface` sur un
magasin partagé. Le service et les signaux ne gardent rien d'un appel à l'autre que ces compteurs, de sorte qu'une
instance sert toutes les requêtes d'un worker ; lisez les listes une fois par worker, pas à chaque requête.

## Évaluer

Construisez la soumission quand la commande est passée ou l'inscription envoyée, et agissez selon la décision :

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

L'évaluation ne contient aucun fait de la soumission : ses constats, ses raisons et ses scores peuvent être gardés à côté
de la commande pour la personne qui la revoit.
