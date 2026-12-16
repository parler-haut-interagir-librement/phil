<!-- phil-dev source-sha256=d3d6a587e5a67799f23e0a9929773731022df7ac4e3919d731e39120d5dc75c7 -->
# Installation

```sh
composer require phil/elections-bundle
```

La recette Flex enregistre le bundle, après phil/poll-bundle, installé avant lui, et écrit
`config/packages/phil_elections.yaml`, ses gestionnaires et ses scrutateurs en commentaire. Sans Flex, enregistrez le
bundle dans `config/bundles.php`, après phil/poll-bundle, dont les sondages gardent les bulletins :

```php
Phil\PollBundle\PhilPollBundle::class => ['all' => true],
Phil\ElectionsBundle\PhilElectionsBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent avec mbstring, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6 ou plus récent.
Il installe `phil/poll-bundle`, `phil/poll`, `phil/resource`, `symfony/clock`, `symfony/config`, `symfony/console`,
`symfony/dependency-injection` et `symfony/uid` ; phil/poll-bundle demande sodium pour les reçus des bulletins anonymes.
Doctrine ORM est suggéré : avec lui, le bundle ajoute ses tables au schéma que génère l'ORM.

## Les tables

Avec le stockage `doctrine` par défaut, le bundle lit et écrit trois tables sur la connexion DBAL nommée par
`connection` (`default`), ses instants dans des colonnes `datetime_utc_immutable` :

| Table | Ce qu'elle garde |
|---|---|
| `phil_elections_elections` | Les élections : portée, titre, description, sièges, questions, anonymat, phase, calendrier avec sa primaire et ses finalistes, l'instant où commence la phase suivante, sondages de la primaire et du scrutin, primaire sautée ou non, candidatures élues, motif d'une annulation, auteur, révision |
| `phil_elections_candidacies` | Les candidatures : élection, membre — uniques ensemble —, nom, déclaration, réponses, état, motif d'une disqualification |
| `phil_elections_decisions` | Les journaux : élection, révision et ligne — la clé —, type, rôle, membre, candidature, motif public, instant |

Les bulletins sont gardés par phil/poll-bundle, dans ses propres tables. Avec Doctrine ORM installé, générez la
migration comme pour les entités de l'application :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sur MySQL et MariaDB, les clés et les identifiants sont stockés avec la collation `utf8mb4_bin`, pour qu'ils se
comparent octet par octet.

## Appliquer le calendrier

Une élection passe d'une phase à la suivante quand `ElectionCycle::run()` ou `ElectionCycle::advance()` trouve sa date
passée. Lancez la commande `phil:elections:advance` toutes les minutes ou toutes les quelques minutes ; elle appelle
`run()` : elle fait avancer au plus 50 élections par défaut (`--limit`, de 1 à 200), les plus en retard d'abord, laisse
à un autre worker l'élection qu'il fait avancer au même moment, et écrit combien elle en a fait avancer. Avec Symfony
Scheduler :

```php
RecurringMessage::every('1 minute', new RunCommandMessage('phil:elections:advance'))
```

ou une ligne cron, `* * * * * bin/console phil:elections:advance`. Deux exécutions simultanées font avancer chaque
élection une seule fois : aucun verrou n'est nécessaire. Entre deux exécutions, une élection reste dans sa phase : une
primaire ou un scrutin se ferme quand même à l'heure, puisque son sondage se ferme de lui-même, mais la phase suivante
s'ouvre à l'exécution suivante.
