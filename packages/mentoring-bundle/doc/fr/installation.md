<!-- phil-dev source-sha256=d2072f5941f62979c9688b1d59b286bee44f0be182315f255eeb7393edc763e4 -->
# Installation

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que le bundle déclare et sur lequel il est testé |
| Symfony | 8.2 ou plus récent | L'injection de dépendances et la configuration |
| Doctrine ORM | 3.8 ou plus récent | Programmes, profils, mentorats, rencontres et notes sont des entités, triées par le `SortDirection` de PHP |
| Doctrine DBAL | 4.6 ou plus récent | Les moments dans son type `datetime_utc_immutable` |
| `symfony/uid` | 8.2 ou plus récent | Les identifiants, UUID de version 7 |
| `symfony/polyfill-php86` | 1.43 ou plus récent | Le `SortDirection` de PHP sous PHP 8.5 |

```sh
composer require phil/mentoring-bundle
```

Avec Symfony Flex, la recette enregistre le bundle ; ses valeurs par défaut ne demandent aucun fichier de
configuration. Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
// config/bundles.php
return [
    // …
    Phil\MentoringBundle\PhilMentoringBundle::class => ['all' => true],
];
```

Le bundle déclare lui-même ses entités à DoctrineBundle. Créez les tables `phil_mentoring_program`,
`phil_mentoring_profile`, `phil_mentoring_mentorship`, `phil_mentoring_meeting` et `phil_mentoring_note` avec les
migrations de l'application :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Le service lit l'heure du service `clock`, que FrameworkBundle enregistre avec `symfony/clock`, et envoie ses
événements par le service `event_dispatcher` quand il existe.
