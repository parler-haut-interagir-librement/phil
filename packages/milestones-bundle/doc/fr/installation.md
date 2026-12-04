<!-- phil-dev source-sha256=f663d2e87fb1de6a8aba4db24d891a5c36e609747ca7a0f5e5a3139c8987fb18 -->
# Installation

```sh
composer require phil/milestones-bundle
```

Puis enregistrez le bundle dans `config/bundles.php` :

```php
Phil\MilestonesBundle\PhilMilestonesBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente et Doctrine DBAL 4.6 ou
une version plus récente. Le bundle lit et écrit par la connexion `doctrine.dbal.default_connection`, et prend l'heure
au service `clock`.

Deux paquets sont facultatifs :

- `symfony/messenger` enregistre le gestionnaire du message `CountTowardGoal` ;
- `symfony/twig-bundle` enregistre les fonctions Twig et le gabarit `@PhilMilestones/progress.html.twig`.

## La table

Les objectifs vivent dans une table, `phil_milestones_goal`, une rangée par objectif, insérée à son premier
changement. Avec DoctrineBundle et l'ORM, le bundle ajoute son mapping, et `doctrine:migrations:diff` écrit la
migration :

| Colonne | Type | Contient |
|---|---|---|
| `id` | `VARCHAR(64)`, clé primaire | L'identifiant de l'objectif. |
| `counter_value` | `BIGINT` | Le compteur : pour un objectif qui compte des jours, le jour de son dernier rafraîchissement. |
| `unlocks` | `TEXT` | Les dates de déblocage et la date de fermeture, dans la forme JSON que `phil/milestones` lit et écrit. |
| `claims` | `INTEGER` | Combien de changements ont pris le verrou de l'objectif : la mise à jour qui prend le verrou ajoute 1. |
| `updated_at` | `DATETIME`, UTC | Quand le compteur ou les déblocages ont changé pour la dernière fois. |

Sans l'ORM, créez la table d'après cette description.
