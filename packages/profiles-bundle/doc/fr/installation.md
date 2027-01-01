<!-- phil-dev source-sha256=286f179cc032f17c60303280e3d35a246081bfb18d1a94a951516a5995b2cb72 -->
# Installation

```sh
composer require phil/profiles-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\ProfilesBundle\PhilProfilesBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-dom` et `ext-mbstring`, Symfony 8.2.2 ou une version plus
récente, et Doctrine ORM 3.8 ou une version plus récente pour le dépôt Doctrine.

## Les services que le bundle lit

| Service | Quand | Option pour en nommer un autre |
|---|---|---|
| `doctrine.orm.default_entity_manager` | `store: doctrine`, la valeur par défaut | `entity_manager` |
| Un `Phil\UserBlocks\UserBlocks` de `phil/user-blocks` | Pour cacher un profil aux membres que son propriétaire bloque | `user_blocks` |
| `http_client` | `link_verification` activée sans vérificateur propre à l'application | `link_verification.http_client` |
| `event_dispatcher` | Quand l'application en a un ; sinon les événements ne vont nulle part | — |

## Les tables

Avec Doctrine, le bundle ajoute son mapping d'attributs à l'ORM et garde trois tables : `phil_profiles_profile`,
`phil_profiles_field` et `phil_profiles_name_change`. Générez la migration avec Doctrine Migrations, comme pour les
entités de l'application.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : le profil, les champs et les anciens noms d'`Ann` ne
sont jamais ceux d'`ann`. `BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs
métadonnées sur MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_profiles_field` | `member` |
| `phil_profiles_name_change` | `member` |
| `phil_profiles_profile` | `member` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.4

Les parties d'un nouveau profil commencent à `only_me`. Une application dont les membres s'attendent à ce que leur
profil soit lu demande l'audience dans son formulaire et la passe à `changePronouns()`, `changeBio()`, `changeLinks()`
et `changeField()` ; pour garder l'ancien départ d'un champ, mettez son `default_audience` à `members`. Les lignes déjà
là gardent leur audience.

Les clés par lesquelles l'annuaire trie et filtre composent les accents. Une ligne écrite avant garde son ancienne clé
jusqu'à son prochain changement, ce qui compte surtout sur PostgreSQL et SQLite. Une migration vide les met à jour, la
même sur chaque base de données :

```php
use Phil\ProfilesBundle\Domain\Identifier;

public function postUp(Schema $schema): void
{
    foreach ($this->connection->fetchAllAssociative('SELECT member, sort_key FROM phil_profiles_profile') as $row) {
        $key = Identifier::key($row['sort_key'], Identifier::MAX_SORT_KEY_LENGTH);

        if ($key !== $row['sort_key']) {
            $this->connection->update('phil_profiles_profile', ['sort_key' => $key], ['member' => $row['member']]);
        }
    }

    foreach ($this->connection->fetchAllAssociative('SELECT member, name, filter_key FROM phil_profiles_field WHERE filter_key IS NOT NULL') as $row) {
        $key = Identifier::key($row['filter_key']);

        if ($key !== $row['filter_key']) {
            $this->connection->update('phil_profiles_field', ['filter_key' => $key], ['member' => $row['member'], 'name' => $row['name']]);
        }
    }
}
```

### Mise à niveau depuis 0.3

Avant la 0.4, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `Ann` avait un profil, `ann` recevait celui-là :
`ann` ne pouvait pas créer le sien, et ce qu'elle changeait s'écrivait sur le profil d'`Ann`. Elle crée son profil après
la migration, et `Ann` vérifie le sien. Un effacement ou un export fait pour l'une des deux avant la migration a aussi
pris ce qui était à l'autre ; un profil effacé ne revient pas des tables.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les membres avec leur longueur, pour qu'`ann`
suivi d'une espace ne lise, n'exporte ni n'efface jamais ce qui est à `ann` ; les tables gardent un seul profil pour les
deux, et enregistrer le second lève la `UniqueConstraintViolationException` de Doctrine. Si les tables contiennent déjà
les deux, la migration s'arrête sur `Duplicate entry` sans perdre une ligne ; trouvez-les avant, supprimez ceux qui ont
les espaces, puis relancez-la :

```sql
SELECT RTRIM(member) FROM phil_profiles_profile
GROUP BY BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
SELECT name, RTRIM(member) FROM phil_profiles_field
GROUP BY name, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```
