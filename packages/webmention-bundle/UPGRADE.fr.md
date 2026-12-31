<!-- phil-dev source-sha256=15ff3d768f1e8ef97317ed575c47e882e368598306ece1120423cdb1a4ba2446 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qu'une application fait quand elle passe d'une version mineure de `phil/webmention-bundle` à la suivante. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.2 à la 0.3

La table ne change pas.

### Quatre méthodes d'un magasin de l'application

Un `Domain\Contract\MentionStore` de l'application, pour qu'une vérification ne défasse jamais une décision ou un
effacement :

- écrit `change(string $id, callable $change): ?Mention` : relire la ligne sous verrou, appliquer le changement, la
  mettre à jour, et ne jamais insérer ; rendre null quand la ligne n'est plus là ;
- écrit `after(?string $id, int $limit): list<Mention>` : toutes les mentions par identifiant, après celle qui est
  donnée ;
- rend, de `remove(string $id): ?Mention`, la mention effacée, lue sous le même verrou, ou null ;
- dans `admit()`, rend due la mention telle qu'il la garde, pas celle qu'on lui donne, et rend `true` quand elle est déjà
  due. Celle qu'il n'a pas est ajoutée par `Mention::received()`, avec l'identifiant, les adresses et la date de celle
  qu'on lui donne.

`Verifier::verify()` rend la mention donnée, inchangée, quand le magasin ne l'a pas : enregistrez-la d'abord.

## De la 0.1 à la 0.2

### Deux colonnes

Avec `store: doctrine`, la table `phil_webmention_mentions` gagne `attempts` (un petit entier, 0 par défaut) et
`attempted_at` (une date, nulle par défaut). Générez la migration et lancez-la avant que le nouveau code vérifie une
mention :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Les lignes déjà là ne demandent rien : une mention due commence sans tentative.

### Un magasin de l'application

`Domain\Contract\MentionStore` a une méthode de plus, `attempt(string $id, DateTimeImmutable $now, DateTimeImmutable
$expired): int`, appelée avant que la source d'une mention soit lue. Le magasin, en une seule opération :

- répond 0 et n'écrit rien quand la dernière tentative a commencé après `$expired` : un autre processus la vérifie ;
- sinon ajoute un aux tentatives, garde `$now` comme la dernière, et répond le compte ;
- répond 1 pour une mention qu'il n'a pas.

`save()` oublie les tentatives d'une mention qui n'est plus due, et `due()` donne les mentions selon leur dernière
tentative, ou selon leur réception quand elles n'en ont pas.

### Une page qui n'est pas lue

`SourcePage::of()` lance `UnreadablePage` pour une page trop coûteuse à lire. `Verifier` la prend pour une source qui ne
répond pas ; une application qui appelle elle-même `SourcePage` l'attrape.
