<!-- phil-dev source-sha256=766d5291c201c1fcea76aabc25d40b1647a0f5876c3bdeae2057c808720c8de1 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qu'une application fait quand elle passe d'une version mineure de `phil/webmention-bundle` à la suivante. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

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
