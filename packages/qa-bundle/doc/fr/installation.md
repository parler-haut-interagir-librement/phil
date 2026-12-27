<!-- phil-dev source-sha256=16f615defcffa281858a06f84c295d1e22aded22c5a856650f3913dc6b4cdd25 -->
# Installation

```sh
composer require phil/qa-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\QaBundle\PhilQaBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou une version plus récente, et
Doctrine ORM 3.8 ou une version plus récente pour le magasin Doctrine. Il trie avec `phil/ranking`, qu'il requiert.

## Les tables

Avec Doctrine, le bundle ajoute son mapping par attributs à l'ORM et garde trois tables : `phil_qa_question`,
`phil_qa_answer` et `phil_qa_vote`. Générez la migration avec Doctrine Migrations, comme pour les entités de
l'application.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les votes, les questions et les réponses d'`Ann` ne
sont jamais ceux d'`ann`, et la section `News` n'est jamais lue pour `news`. `BinaryKeysListener` donne à ces champs la
collation binaire quand l'ORM charge leurs métadonnées sur MySQL ou MariaDB ; le mappage lui-même reste le même sur
toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_qa_answer` | `author` |
| `phil_qa_question` | `section`, `author`, `accepted_by`, `closed_by` |
| `phil_qa_vote` | `voter` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.3

Avant la 0.4, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `ann` votait après `Ann`, rien n'était écrit pour
elle, et retirer ce vote enlevait celui d'`Ann` : elle vote de nouveau. Avec une seule réponse par membre, la réponse
d'`ann` était refusée après celle d'`Ann` : elle répond de nouveau. Un effacement fait pour l'une des deux avant la
migration a aussi donné les questions et les réponses de l'autre au remplaçant, ce que les tables ne permettent pas de
défaire.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les membres avec leur longueur, pour qu'`ann`
suivi d'une espace ne lise ni n'enlève jamais ce qui est à `ann` ; la table des votes garde un seul vote pour les deux,
et enregistrer le second lève la `UniqueConstraintViolationException` de Doctrine. Si les tables contiennent déjà les
deux, la migration s'arrête sur `Duplicate entry` sans perdre une ligne ; trouvez-les avant, supprimez ceux qui ont les
espaces, puis relancez-la :

```sql
SELECT post_id, RTRIM(voter) FROM phil_qa_vote
GROUP BY post_id, BINARY RTRIM(voter), RTRIM(voter) HAVING COUNT(*) > 1;
```

## Qui modère

Par défaut, chaque membre pose des questions, répond et vote dans chaque section, et seuls les membres listés sous
`moderators` modèrent. Une application qui a ses propres rôles implémente `QaPolicyInterface` et la nomme dans
`policy` ; voyez [Questions et réponses](questions-and-answers.md#la-politique).

## La réputation

Avec `phil/reputation` installé, nommez son service `Reputation` dans `reputation.service` : un vote reconnaît l'auteur
du message comme `helpful`, une réponse acceptée comme `accepted`. Voyez [Votes et réputation](votes-and-reputation.md).

```sh
composer require phil/reputation
```

```yaml
# config/packages/phil_qa.yaml
phil_qa:
    reputation:
        service: Phil\Reputation\Reputation
```

## Les blocages

Avec `phil/user-blocks` installé, nommez son service `UserBlocks` dans `user_blocks` : deux membres dont l'un bloque
l'autre ne répondent ni ne votent sur les messages l'un de l'autre. Voyez [Questions et
réponses](questions-and-answers.md#les-blocages).

## Les tâches planifiées

Deux méthodes de `QaMaintenance` ont leur place dans le planificateur de l'application : `refreshKeys()`, qui garde à
jour l'ordre Hot des listes, et `remindAcceptance()`, quand `reminder_days` est défini. Voyez
[Questions et réponses](questions-and-answers.md#les-taches-planifiees).
