# Installation

```sh
composer require phil/content-expiry
```

The package needs PHP 8.5 or later, and `phil/content-bundle` installed in a Symfony application. The dates are applied by
`phil/scheduled-transitions-bundle`, from 0.3, whose runs must be set up. The templates also need `twig/twig`,
`symfony/twig-bridge` and `symfony/translation`.

## The services

It is a library, not a bundle: the application declares the services it uses.

```php
// config/services.php
use Phil\ContentExpiry\Action\ExpiryActions;
use Phil\ContentExpiry\Action\MoveToSection;
use Phil\ContentExpiry\Action\UnpublishContent;
use Phil\ContentExpiry\Audit\AuditExpiry;
use Phil\ContentExpiry\Command\RunExpiryCommand;
use Phil\ContentExpiry\Content\ContentManagerInspector;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpiryAccess;
use Phil\ContentExpiry\Contract\ExpirySchedule;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Dbal\DbalExpiryStore;
use Phil\ContentExpiry\Event\ContentExpired;
use Phil\ContentExpiry\Event\ContentVerified;
use Phil\ContentExpiry\Event\ExpiryClosed;
use Phil\ContentExpiry\Event\ExpiryPlanned;
use Phil\ContentExpiry\Expiration;
use Phil\ContentExpiry\ExpiryPlanner;
use Phil\ContentExpiry\Freshness;
use Phil\ContentExpiry\PersonalData;
use Phil\ContentExpiry\Publishing\TrackPublishedContent;
use Phil\ContentExpiry\Reminders;
use Phil\ContentExpiry\Reviews;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Rule\ExpiryRules;
use Phil\ContentExpiry\Scheduling\ExpiryTransitionHandler;
use Phil\ContentExpiry\Scheduling\SchedulerExpirySchedule;
use Phil\ContentExpiry\Visibility;
use Phil\ContentExpiry\Workflow\EmbargoGuard;
use Phil\Publishing\PagePublished;
use Phil\ScheduledTransitionsBundle\PhilScheduledTransitionsBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire();

    $services->set(ExpiryRules::class)->autowire(false)->args([
        inline_service(ExpiryRule::class)->args(['$kind' => 'article', '$datedAfterDays' => 730]),
        inline_service(ExpiryRule::class)->args(['$kind' => 'procedure', '$reviewEveryDays' => 180]),
    ]);

    $services->set(DbalExpiryStore::class)->args(['$connection' => service('doctrine.dbal.default_connection')]);
    $services->alias(ExpiryStore::class, DbalExpiryStore::class);
    $services->set(ContentManagerInspector::class);
    $services->alias(ContentInspector::class, ContentManagerInspector::class);
    $services->set(SchedulerExpirySchedule::class);
    $services->alias(ExpirySchedule::class, SchedulerExpirySchedule::class);

    // Written by the application: see "Verification".
    $services->alias(ExpiryAccess::class, App\Content\SymfonyExpiryAccess::class);

    $services->set(UnpublishContent::class)->tag('app.expiry_action');
    $services->set(MoveToSection::class)->arg('$field', 'section')->tag('app.expiry_action');
    $services->set(ExpiryActions::class)->args([tagged_iterator('app.expiry_action')]);

    $services->set(ExpiryPlanner::class);
    $services->set(Reviews::class);
    $services->set(Freshness::class);
    $services->set(Visibility::class);
    $services->set(Expiration::class);
    $services->set(Reminders::class);
    $services->set(PersonalData::class);
    $services->set(RunExpiryCommand::class)->tag('console.command');

    // Before the handler over symfony/workflow, whose priority is 0.
    $services->set(ExpiryTransitionHandler::class)->tag(PhilScheduledTransitionsBundle::HANDLER_TAG, ['priority' => 10]);
    $services->set(EmbargoGuard::class)
        ->tag('kernel.event_listener', ['event' => EmbargoGuard::EVENT])
        ->tag('kernel.event_listener', ['event' => EmbargoGuard::DRAFT_EVENT]);
    $services->set(TrackPublishedContent::class)->tag('kernel.event_listener', ['event' => PagePublished::class]);

    // With phil/audit-bundle.
    $services->set(AuditExpiry::class)
        ->tag('kernel.event_listener', ['event' => ContentExpired::class, 'method' => 'onExpired'])
        ->tag('kernel.event_listener', ['event' => ContentVerified::class, 'method' => 'onVerified'])
        ->tag('kernel.event_listener', ['event' => ExpiryPlanned::class, 'method' => 'onPlanned'])
        ->tag('kernel.event_listener', ['event' => ExpiryClosed::class, 'method' => 'onClosed']);
};
```

The connection is the one the contents and the scheduler are stored with: a date and its planned transition are then saved
together, or not at all.

## The table

A Doctrine Migrations migration adds it: see [Storage](storage.md).

## The daily run

```sh
bin/console phil:content-expiry:run
```

It closes what was planned for deleted contents, and sends the review reminders, at most `--limit` of them, 100 by default.
Run it once with `--track` after the installation, and after adding a rule: it follows the contents already online. Their
delays count from that day, so that a whole site does not lapse at once.

The dates themselves are applied by the runs of `phil/scheduled-transitions-bundle`.

## Templates and translations

```yaml
# config/packages/twig.yaml
twig:
    paths:
        '%kernel.project_dir%/vendor/phil/content-expiry/templates': PhilContentExpiry

# config/packages/translation.yaml
framework:
    translator:
        paths: ['%kernel.project_dir%/vendor/phil/content-expiry/translations']
```
