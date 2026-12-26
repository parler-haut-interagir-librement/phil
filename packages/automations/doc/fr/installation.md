<!-- phil-dev source-sha256=54b98f394e55dbff1d879cf8dcd412ee42015d967b1f6bff0ff025a577d9d1fc -->
# Installation

```sh
composer require phil/automations
```

La bibliothèque exige PHP 8.5 ou une version plus récente et les composants de Symfony 8.2.2 dont elle dépend :
Messenger, Scheduler, ExpressionLanguage, Cache et le client HTTP. Les magasins de base de données exigent
`doctrine/dbal` 4.5 ou une version plus récente :

```sh
composer require doctrine/dbal
```

## Déclarer les services dans Symfony

La bibliothèque ne déclare aucun service. Dans une application Symfony, enregistrez les déclencheurs et les actions des
paquets avec les deux étiquettes que nomment les attributs, et construisez le catalogue à partir d'elles :

```yaml
# config/services.yaml
services:
    _instanceof:
        Phil\Automations\Contract\Trigger:
            tags: ['phil.automations.trigger']
        Phil\Automations\Contract\Action:
            tags: ['phil.automations.action']

    Phil\Automations\Expression\ExpressionConditions: ~

    Phil\Automations\Catalogue\Catalogue:
        arguments:
            $triggers: !tagged_iterator phil.automations.trigger
            $actions: !tagged_iterator phil.automations.action
            $evaluators: ['@Phil\Automations\Expression\ExpressionConditions']

    Phil\Automations\Dbal\DbalDefinitions: ~
    Phil\Automations\Dbal\DbalRunStore: ~
    Phil\Automations\Dbal\DbalStepCounts: ~
    Phil\Automations\Definition\DefinitionValidator: ~
    # Every definition published is checked against the catalogue first.
    Phil\Automations\Definition\ValidatedDefinitions:
        arguments:
            $definitions: '@Phil\Automations\Dbal\DbalDefinitions'
    Phil\Automations\Contract\Definitions: '@Phil\Automations\Definition\ValidatedDefinitions'
    Phil\Automations\Contract\RunStore: '@Phil\Automations\Dbal\DbalRunStore'
    # Optional: without it, the engine counts nothing.
    Phil\Automations\Contract\StepCounts: '@Phil\Automations\Dbal\DbalStepCounts'

    Phil\Automations\Engine\AutomationEngine: ~
    Phil\Automations\Messenger\AdvanceRunHandler: ~
    Phil\Automations\Messenger\ResumeDueRunsHandler: ~
    Phil\Automations\Messenger\AutomationsSchedule: ~
```

Acheminez les deux messages vers un transport asynchrone, et lancez un *worker* sur celui-ci et sur la planification :

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            automations: '%env(MESSENGER_TRANSPORT_DSN)%'
        routing:
            Phil\Automations\Messenger\AdvanceRun: automations
            Phil\Automations\Messenger\ResumeDueRuns: automations
```

```sh
php bin/console messenger:consume automations scheduler_automations
```

La planification `automations` ne garde aucun état d'elle-même : donnez-lui-en un, avec un verrou, dans la configuration
de l'application. Après un arrêt, les tops manqués entre-temps n'en font alors qu'un, puisqu'un top reprend chaque
exécution due jusqu'à sa limite et que le top suivant continue :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        automations:
            stateful: true                     # the last run in cache.scheduler, the lock scheduler_automations
            process_only_last_missed_run: true
```

`cache.scheduler` est bâti sur `cache.app`, qui garde ses éléments sur le système de fichiers par défaut, et le verrou
vient de `lock.factory`, quand ce service existe : quand les *workers* de la planification tournent sur plusieurs hôtes,
nommez dans `cache_pool` et `lock_factory` un pool et un magasin de verrous partagés, comme Redis ou une base de
données. Un verrou empêche seulement deux *workers* d'envoyer le même top : un message que Messenger livre de nouveau
après un échec atteint quand même le *handler* une deuxième fois.

Passez ensuite au moteur, depuis un écouteur, chaque événement qu'un déclencheur lit :

```php
use Phil\Automations\Engine\AutomationEngine;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class StartAutomations
{
    public function __construct(private AutomationEngine $engine)
    {
    }

    public function __invoke(OrderPaid $event): void
    {
        $this->engine->handle($event);
    }
}
```

`Trigger::events()` liste les classes que lit chaque déclencheur, pour un écouteur qui les écoute toutes.

Les tables viennent de `configureSchema()` des magasins : voir [Stockage](storage.md).
