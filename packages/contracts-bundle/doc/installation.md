# Installation

```sh
composer require phil/contracts-bundle
```

Then register the bundle in `config/bundles.php`, after DoctrineBundle:

```php
Phil\ContractsBundle\PhilContractsBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2 or later and the Doctrine ORM 3.8 or later. Without DoctrineBundle the
bundle registers no service: an application storing contracts otherwise declares them itself, with its own
`ContractRepository`.

## The tables

With DoctrineBundle, the bundle maps its domain models — `phil_contract`, `phil_contract_signer` and
`phil_contract_journal` — and Doctrine Migrations generates them with the application's own:

```sh
bin/console doctrine:migrations:diff
```

## The daily command

Reminders, expiries and endings are run once a day, by cron or Symfony Scheduler:

```sh
bin/console phil:contracts:follow-up
```

## Sending the links

The bundle sends no mail: the application listens to `SignatureRequested` and mails the signer a link to its own
signing page, built from the event's token. The page calls `Contracts::open()`, shows the document, then calls
`Contracts::sign()` or `Contracts::decline()`; see [Contracts](contracts.md).

## Optional packages

| Package | What it adds |
|---|---|
| symfony/console | The command `phil:contracts:follow-up`. |
| phil/privacy-bundle | The contracts and signatures in a person's access request. |
