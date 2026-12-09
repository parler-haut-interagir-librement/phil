<!-- phil-dev source-sha256=da9f06a8b3cac91df1c4f9a587c1df096670efd7f94297b978bc8ec16e3ed928 -->
# Installation

```sh
composer require phil/tasks-bundle
```

Symfony Flex inscrit le bundle et copie `config/packages/phil_tasks.yaml`, ses options en commentaire. Sans Flex,
inscrivez-le dans `config/bundles.php` :

```php
Phil\TasksBundle\PhilTasksBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente, Doctrine DBAL 4.6 ou
une version plus récente et phil/recurrence.

## Les tables

Le bundle garde ses tableaux et ses tâches dans quatre tables d'une connexion Doctrine DBAL, `default` à moins que
`phil_tasks.connection` en nomme une autre : `phil_tasks_boards`, `phil_tasks_tasks`, `phil_tasks_assignees` et
`phil_tasks_links`. Avec Doctrine ORM installé, le bundle les ajoute au schéma que l'ORM génère pour cette connexion,
pour qu'une migration les crée :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Sans l'ORM, créez-les depuis `TaskTables::configure()`, qui les ajoute à un schéma DBAL.

## La politique

Chaque membre fait partie de chaque équipe et la gère tant que l'application ne dit pas autre chose. Une application
de plusieurs équipes écrit sa politique, comme le montrent les [Points d'extension](extension-points.md), et la nomme
dans [la configuration](configuration.md).
