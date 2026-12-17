# Installation

## Requirements

PHP 8.5 or later, Symfony 8.2.2 with FrameworkBundle, SecurityBundle and TwigBundle, and Doctrine DBAL 4.6 with
DoctrineBundle. The pages need Symfony's CSRF protection and Security: the container refuses to build without them,
unless the pages are turned off.

## Installing

```sh
composer require phil/assessment-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_assessment.yaml` and
`config/routes/phil_assessment.yaml`, which puts the pages under `/assessment`. Without Flex:

```php
// config/bundles.php
return [
    // …
    Phil\AssessmentBundle\PhilAssessmentBundle::class => ['all' => true],
];
```

```yaml
# config/routes/phil_assessment.yaml
phil_assessment:
    resource: '@PhilAssessmentBundle/config/routes.php'
    prefix: /assessment
```

```yaml
# config/packages/framework.yaml
framework:
    csrf_protection: true
```

The pages ask for a person signed in through Symfony Security, by the identifier of their user, and give the roles
`ROLE_ASSESSMENT_GRADER` and `ROLE_ASSESSMENT_MANAGER` to the markers and the managers of the bank; see
[Configuration](configuration.md).

## The tables

With the ORM, the bundle adds its tables to the schema the ORM generates for its connection:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Without the ORM, the application creates them from `AssessmentTables::configure()`; see
[Storage and privacy](storage-and-privacy.md).

## A first assessment

The bank and its assessments come from a document of the exchange format of phil/assessment, imported by a manager on
`/assessment/admin` or by the command:

```sh
php bin/console phil:assessment:import questions.json
```

A person signed in then opens `/assessment/{id}`, starts an attempt, answers, and sends it. The JavaScript of the timer
comes with the bundle's `assets/package.json`, which Symfony UX registers as the Stimulus controller
`phil--assessment-bundle--timer`; the pages work without it.
