<!-- phil-dev source-sha256=9128a466847610035f1bdd75b2d7577bef40fd9dc48f430ab1eb1203b7e8e000 -->
# Installation

```sh
composer require phil/content-expiry
```

Le paquet exige PHP 8.5 ou une version plus récente, et `phil/content-bundle` installé dans une application Symfony.
Les dates sont appliquées par `phil/scheduled-transitions-bundle`, à partir de 0.3, dont les passages doivent être en
place. Les gabarits demandent aussi `symfony/twig-bundle`, `symfony/ux-twig-component` et `symfony/translation`, ainsi
que les recettes de `phil/ux-kit-bundle`, que ce paquet exige.

## Les services

C'est une bibliothèque, pas un bundle : l'application déclare les services qu'elle emploie.

```php
// config/services.php
use Phil\ContentExpiry\Action\ExpiryActions;
use Phil\ContentExpiry\Action\MoveToSection;
use Phil\ContentExpiry\Action\TrashContent;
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
use Phil\ContentExpiry\MissedDates;
use Phil\ContentExpiry\PersonalData;
use Phil\ContentExpiry\Publishing\TrackPublishedContent;
use Phil\ContentExpiry\Reminders;
use Phil\ContentExpiry\Reviews;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Rule\ExpiryRules;
use Phil\ContentExpiry\Scheduling\ExpiryTransitionHandler;
use Phil\ContentExpiry\Scheduling\SchedulerExpirySchedule;
use Phil\ContentExpiry\Trash\RemoveExpiryOnRestore;
use Phil\ContentExpiry\Visibility;
use Phil\ContentExpiry\Workflow\EmbargoGuard;
use Phil\Publishing\PagePublished;
use Phil\ScheduledTransitionsBundle\PhilScheduledTransitionsBundle;
use Phil\TrashBundle\Application\Event\ResourceRestored;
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
    // With phil/trash-bundle.
    $services->set(TrashContent::class)->tag('app.expiry_action');
    $services->set(RemoveExpiryOnRestore::class)->tag('kernel.event_listener', ['event' => ResourceRestored::class]);
    $services->set(ExpiryActions::class)->args([tagged_iterator('app.expiry_action')]);

    $services->set(ExpiryPlanner::class);
    $services->set(Reviews::class);
    $services->set(Freshness::class);
    $services->set(Visibility::class);
    $services->set(Expiration::class);
    $services->set(MissedDates::class);
    // The runs that try to send a reminder before it is given up on.
    $services->set(Reminders::class)->arg('$maxAttempts', 5);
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

La connexion est celle où sont gardés les contenus et l'horaire : une date et sa transition planifiée sont alors
enregistrées ensemble, ou pas du tout.

`phil/audit-bundle` écrit les faits avec le sérialiseur que l'application nomme dans `phil_audit.serializer`.

## La table

Une migration de Doctrine Migrations l'ajoute : voir [Stockage](storage.md).

## Le passage quotidien

```sh
bin/console phil:content-expiry:run
```

Il clôt ce qui était planifié pour des contenus supprimés, planifie de nouveau les dates [que l'horaire a
abandonnées](dates.md#une-date-manquée), et envoie les rappels de vérification, au plus `--limit`, 100 par défaut. Il
échoue quand un écouteur a échoué.

Lancez-le une fois avec `--track` après l'installation, et après l'ajout d'une règle : il suit alors les contenus déjà
en ligne. Leurs délais comptent à partir de ce jour, pour que tout un site ne soit pas échu d'un coup.

Les dates elles-mêmes sont appliquées par les passages de `phil/scheduled-transitions-bundle`.

## Gabarits et traductions

Les gabarits sont dessinés avec des composants du kit UX de PHIL, que l'application installe dans ses propres
`templates/` :

```sh
php bin/console ux:install alert --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install checkbox --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install field --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install input --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install select --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install table --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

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
