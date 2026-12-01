<!-- phil-dev source-sha256=0cd2a6f1a901241258340fc12bba5b1d69c8d1ab3fe9aac04abf60772effb587 -->
# Identifiant daté

| Type | Genre | Rôle |
|---|---|---|
| `Contract\DatedIdentifiable` | interface | `datedId()`, `assignDatedId()`, `datedIdTime()` |
| `DatedIdentifierEntity` | trait | La clé primaire `id`, une colonne `guid` |
| `DatedIdentifierListener` | écouteur : `prePersist` | Donne à un nouvel enregistrement un UUID v7 de l'heure de l'horloge |

L'identifiant est un UUID v7 de `symfony/uid` : 48 bits de millisecondes suivis de bits aléatoires. Les identifiants se
trient dans l'ordre de leur création, une clé primaire sur eux reste compacte, et tout outil qui lit un UUID lit
celui-ci, sans format maison à documenter ni à analyser.

```php
$ticket->datedId();                                // '019a4f2e-…', known once persisted
$ticket->datedIdTime();                            // the moment it holds
```

Un identifiant donné à l'avance est gardé, et doit être un UUID v7 : `assignDatedId()` refuse tout le reste.

L'heure de création se lit dans l'identifiant : là où cette heure est elle-même sensible, utilisez un identifiant
aléatoire. L'écouteur doit être enregistré, puisque rien d'autre ne donne sa clé à l'entité.

## Chercher une période

La clé se trie dans l'ordre du temps sur SQLite, PostgreSQL et MySQL, donc une période se trouve sur la clé primaire
elle-même, sans colonne de date ni index à elle. `UuidV7::createBoundaries()` donne le plus petit et le plus grand
identifiant d'une milliseconde : la période commence au plus petit identifiant de sa première milliseconde, inclus, et
s'arrête avant le plus petit identifiant de la première milliseconde qui la suit.

```php
use Symfony\Component\Uid\UuidV7;

[$from] = UuidV7::createBoundaries(new DateTimeImmutable('2026-11-01 00:00 UTC'));
[$to] = UuidV7::createBoundaries(new DateTimeImmutable('2026-12-01 00:00 UTC'));

$tickets = $manager->createQueryBuilder()
    ->select('t')
    ->from(Ticket::class, 't')
    ->where('t.id >= :from')
    ->andWhere('t.id < :to')
    ->orderBy('t.id')
    ->setParameter('from', $from->toRfc4122())
    ->setParameter('to', $to->toRfc4122())
    ->getQuery()
    ->getResult();
```

Les bornes passent sous leur forme texte, en minuscules, la forme que le trait enregistre. La colonne `guid` est le
type natif `uuid` sur PostgreSQL, qui compare des octets, et du texte sur SQLite et MySQL, où les chiffres se trient
avant les lettres minuscules sous la collation binaire que `BinaryKeysListener` donne à la clé comme sous la collation
par défaut. Les bornes sont coupées à la milliseconde, et leur heure se lit en UTC : une période donnée dans un fuseau
local se trouve à partir du moment qu'elle nomme. Un enregistrement dont l'identifiant a été donné à l'avance se trouve
à l'heure que cet identifiant porte, pas à l'heure de son enregistrement.
