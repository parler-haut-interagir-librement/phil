<!-- phil-dev source-sha256=2dc40f47198038a086ceb84a1399da8113ee37c9b09d58a83a16c54ad6964a01 -->
# Installation

## Prérequis

PHP 8.5 ou plus, Symfony 8.2 ou plus, DoctrineBundle avec l'ORM, et `phil/reservation-bundle` 0.3 ou plus avec ses ressources
déjà créées. Les pages demandent aussi :

```sh
composer require phil/availability-bundle symfony/security-bundle symfony/security-csrf symfony/twig-bundle symfony/ux-twig-component
```

Avec Flex, la recette inscrit le bundle, écrit sa configuration et importe ses routes. Sans lui :

```php
// config/bundles.php
return [
    Phil\AvailabilityBundle\PhilAvailabilityBundle::class => ['all' => true],
];
```

Les pages dessinent avec des recettes de `phil/ux-kit-bundle` : `error-summary`, `skip-link` et `table`. Sa documentation dit
comment les copier dans l'application.

## Les tables

Quatre tables rejoignent le schéma de l'ORM : les absences, les dates à part, les réglages des ressources et l'état des flux.

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Une ressource supprimée emporte ses absences et ses dates à part. Les tables sont essayées sur MySQL, MariaDB,
PostgreSQL et SQLite.

## Les pages

```yaml
# config/routes/phil_availability.yaml
phil_availability:
    resource: '@PhilAvailabilityBundle/config/routes.php'
    prefix: /absences
```

Aucune n'est publique. Un responsable a le rôle `ROLE_AVAILABILITY_MANAGER`, ou celui que nomme la configuration, et change
les absences de toutes les ressources. Ensuite, sur la page de chaque ressource, il écrit l'identifiant du compte de la
personne qu'elle est : cette personne inscrit ses propres absences. C'est l'identifiant d'utilisateur du jeton de sécurité.

## Les jours fériés

```sh
composer require phil/calendar-import
```

Mettez l'adresse du flux dans une variable d'environnement : celle d'un calendrier privé est un secret. Aucune page ne
l'écrit ni ne la montre.

```yaml
phil_availability:
    holidays:
        feeds:
            quebec: { label: 'Québec', address: '%env(HOLIDAYS_QUEBEC)%' }
```

**Une ressource ne suit aucun calendrier tant que sa page ne le dit pas**, et un flux jamais lu ne ferme rien : la page des
jours fériés le dit en gras.

## Les tâches planifiées

Avec Symfony Scheduler et Messenger :

```sh
bin/console messenger:consume scheduler_phil_availability
```

Sans eux, deux tâches cron. Lancez la première toutes les 15 minutes, puisqu'elle ne lit que les flux dus, et la seconde une
fois par jour :

```sh
bin/console phil:availability:refresh-holidays
bin/console phil:availability:purge
```

**Sans l'un des deux, aucun jour férié n'est lu et aucune absence n'est jamais effacée.**
