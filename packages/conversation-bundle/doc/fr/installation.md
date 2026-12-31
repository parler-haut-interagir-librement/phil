<!-- phil-dev source-sha256=dc6ec779c145f4890948bfebb726983cc8855c6b5072495271126ef3b564fb3d -->
# Installation

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-sodium` et `ext-mbstring`, Symfony 8.2.2 ou une version plus récente avec
son composant KeyManagement, Doctrine DBAL 4 avec DoctrineBundle, et les blocages entre membres :
phil/user-blocks-bundle, qui les garde dans ses propres tables, ou [un autre service](configuration.md#user_blocks).
Pour les pages : Twig, Symfony UX Twig Component, Routing, la protection CSRF de Symfony Security, et les recettes
`Button`, `Badge` et `Textarea` du kit. Facultatifs : l'ORM Doctrine, pour les tables ajoutées au schéma qu'il génère ; la console, pour la commande de rotation ; Symfony
Security, pour le participant courant ; `phil/notifications-bundle`, MercureBundle et `phil/privacy-bundle`.

## Activer le bundle

```sh
composer require phil/conversation-bundle phil/user-blocks-bundle
```

```php
// config/bundles.php
return [
    // …
    Symfony\Component\KeyManagement\KeyManagementBundle::class => ['all' => true],
    Phil\UserBlocksBundle\PhilUserBlocksBundle::class => ['all' => true],
    Phil\ConversationBundle\PhilConversationBundle::class => ['all' => true],
];
```

## La recette

La recette Flex du bundle l'enregistre dans `config/bundles.php`, écrit `config/packages/phil_conversation.yaml`, qui
nomme la clé maîtresse `%env(PHIL_CONVERSATION_KEY)%`, ajoute `PHIL_CONVERSATION_KEY=conversations` à `.env`, et importe
les pages sous `/messages` dans `config/routes/phil_conversation.yaml`. Le service de gestion de clés doit alors détenir
une clé maîtresse de ce nom, comme ci-dessous. La recette se trouve dans le dépôt de recettes de PHIL, lu une fois que
l'application inscrit ce dépôt dans `extra.symfony.endpoint` ; sans cela, enregistrez le bundle et écrivez la
configuration à la main.

## Le service de gestion de clés

Les conversations ne sont jamais gardées en clair : `phil_conversation.encryption.key` est obligatoire, et nomme une
clé maîtresse d'un client du composant KeyManagement. Un client local détient lui-même ses clés, depuis
l'environnement :

```yaml
# config/packages/key_management.yaml
key_management:
    clients:
        local: 'sodium://?keys[conversations]=%env(CONVERSATIONS_MASTER_KEY)%'
```

```sh
# 32 random bytes in base64url, kept in the secrets of the application, never in the repository
php -r 'echo rtrim(strtr(base64_encode(random_bytes(32)), "+/", "-_"), "="), PHP_EOL;'
```

Le client d'un service infonuagique de gestion de clés y nomme plutôt sa clé ; voyez la documentation du composant. Le
bundle emploie le client par défaut du composant, ou celui que nomme `phil_conversation.encryption.kms`. Quand ce client
n'est pas défini, le conteneur s'arrête et dit quoi changer. Voyez [Chiffrement au repos](encryption.md).

## Les tables

Le bundle garde quatre tables par DBAL, sur la connexion que nomme `phil_conversation.connection`. Avec l'ORM Doctrine,
elles sont ajoutées au schéma qu'il génère pour cette connexion, de sorte que les migrations de l'application les
créent :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, `ConversationTables::configure()` les ajoute à un `Schema`, à partir duquel une migration ou un script écrit
le SQL :

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\ConversationBundle\Infrastructure\Doctrine\ConversationTables;

$platform = $connection->getDatabasePlatform();

foreach (ConversationTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
    $connection->executeStatement($sql);
}
```

| Table | Contenu |
|---|---|
| `phil_conversation` | Une conversation : son UUID, son genre, son sujet scellé et le nom de sa clé maîtresse, son début, l'instant et la séquence de son dernier message et, pour une conversation directe, l'empreinte de ses deux participants, unique |
| `phil_conversation_participant` | Un participant d'une conversation : son identifiant, son arrivée, la séquence du dernier message qu'il a lu, s'il l'a mise en sourdine, son départ |
| `phil_conversation_message` | Un message : sa séquence, son UUID, sa conversation, son auteur, son corps scellé et le nom de sa clé maîtresse, son envoi |
| `phil_conversation_reception` | Qui un participant laisse démarrer une conversation avec lui, quand ce n'est pas tout le monde |

Les instants sont gardés en UTC. Le bundle fonctionne sur MySQL 8.4, PostgreSQL 17 et SQLite.

Les participants se comparent octet par octet : `Ada` et `ada` sont deux participants. Sur MySQL et MariaDB, dont les
collations par défaut ignorent la casse et les accents, leurs colonnes prennent `utf8mb4_bin`, d'après la plateforme
donnée à `configure()`.

### Mettre à niveau depuis la 0.2

Les blocages entre membres sont obligatoires. Installez phil/user-blocks-bundle, ou faites de
[`ParticipantInteractions` et `BlockList`](extension-points.md#participantinteractions-et-blocklist) un alias du service
de vos propres blocages ; d'ici là, le conteneur s'arrête et le dit. `Reception` prend le `ParticipantInteractions` en
deuxième argument, sans valeur par défaut, et les contacts après lui.

#### Copier les blocages avant que leur table disparaisse

**La migration supprime `phil_conversation_block`, et avec elle les blocages entre membres : seule une sauvegarde les
ramène.** Une personne bloquée pourrait alors réécrire au membre qui l'a bloquée. Sauvegardez la base, puis suivez cet
ordre :

1. Installez phil/user-blocks-bundle, mettez ce bundle à jour et lancez `doctrine:migrations:diff`. N'exécutez pas encore
   la migration : elle crée `phil_user_blocks_restriction` et supprime `phil_conversation_block` sans rien entre les deux.
2. Dans son `up()`, placez les deux requêtes de votre base après `CREATE TABLE phil_user_blocks_restriction` et juste
   avant `DROP TABLE phil_conversation_block`, chacune dans son propre `$this->addSql()`. Si une migration antérieure a
   créé la première table, seule la deuxième ligne compte.
3. Lancez `doctrine:migrations:migrate`.

La première requête change en blocage sans fin, comme l'était l'ancien, une sourdine, une mise en ignoré ou un blocage à
échéance qu'un membre a déjà pris envers la même personne ; la seconde copie les autres. La table ne gardait pas la date
d'un blocage : ils sont datés de la copie.

```sql
-- MySQL and MariaDB
UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
WHERE EXISTS (
    SELECT 1 FROM phil_conversation_block b
    WHERE b.participant = phil_user_blocks_restriction.owner
        AND CONCAT('member:', b.blocked) = phil_user_blocks_restriction.target
);
INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
SELECT b.participant, CONCAT('member:', b.blocked), 'block', UTC_TIMESTAMP(), NULL
FROM phil_conversation_block b
WHERE NOT EXISTS (
    SELECT 1 FROM phil_user_blocks_restriction r
    WHERE r.owner = b.participant AND r.target = CONCAT('member:', b.blocked)
);
```

```sql
-- PostgreSQL
UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
WHERE EXISTS (
    SELECT 1 FROM phil_conversation_block b
    WHERE b.participant = phil_user_blocks_restriction.owner
        AND 'member:' || b.blocked = phil_user_blocks_restriction.target
);
INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
SELECT b.participant, 'member:' || b.blocked, 'block', CURRENT_TIMESTAMP AT TIME ZONE 'UTC', NULL
FROM phil_conversation_block b
WHERE NOT EXISTS (
    SELECT 1 FROM phil_user_blocks_restriction r
    WHERE r.owner = b.participant AND r.target = 'member:' || b.blocked
);
```

```sql
-- SQLite
UPDATE phil_user_blocks_restriction SET level = 'block', ends_at = NULL
WHERE EXISTS (
    SELECT 1 FROM phil_conversation_block b
    WHERE b.participant = phil_user_blocks_restriction.owner
        AND 'member:' || b.blocked = phil_user_blocks_restriction.target
);
INSERT INTO phil_user_blocks_restriction (owner, target, level, since, ends_at)
SELECT b.participant, 'member:' || b.blocked, 'block', CURRENT_TIMESTAMP, NULL
FROM phil_conversation_block b
WHERE NOT EXISTS (
    SELECT 1 FROM phil_user_blocks_restriction r
    WHERE r.owner = b.participant AND r.target = 'member:' || b.blocked
);
```

Les requêtes nomment les tables par défaut, sur une seule connexion : changez `phil_user_blocks_` si vous avez réglé
`table_prefix`. Avec les deux bundles sur deux connexions, ou vos propres blocages derrière `ParticipantInteractions`,
copiez chaque paire `participant`, `blocked` avec votre code, et ne supprimez la table que dans une migration suivante.

#### La collation des participants

Sur MySQL et MariaDB, lancez `doctrine:migrations:diff`, ou changez les trois colonnes vous-même :

```sql
ALTER TABLE phil_conversation_participant
    MODIFY participant VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
ALTER TABLE phil_conversation_message
    MODIFY author VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
ALTER TABLE phil_conversation_reception
    MODIFY participant VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
```

D'ici là, `Conversations` ne donne à un participant rien d'une autre graphie, mais effacer `Ada` efface encore les
messages et les participations de `ada` : migrez avant le prochain effacement.

#### Les sujets des personnes déjà effacées

Un effacement d'une version antérieure laissait le sujet que la personne avait écrit. Cette requête, la même sur MySQL,
MariaDB, PostgreSQL et SQLite, vide le sujet de chaque conversation dont le premier message n'a plus d'auteur ;
ajoutez-la à la migration :

```sql
UPDATE phil_conversation SET subject = NULL, subject_key = NULL
WHERE EXISTS (
    SELECT 1 FROM phil_conversation_message m
    WHERE m.conversation_id = phil_conversation.id AND m.author IS NULL
        AND NOT EXISTS (
            SELECT 1 FROM phil_conversation_message e
            WHERE e.conversation_id = m.conversation_id AND e.seq < m.seq
        )
);
```

## Les routes

```yaml
# config/routes/phil_conversation.yaml
phil_conversation:
    resource: '@PhilConversationBundle/config/routes.php'
    prefix: /messages
```

Placez le préfixe derrière le pare-feu de l'application : sans participant connecté, les pages sont refusées.

## Les recettes du kit

Les pages dessinent leurs boutons, leurs comptes et leurs zones de texte avec les recettes `Button`, `Badge` et
`Textarea` du kit, installées par le Symfony UX Toolkit et employées telles quelles :

```sh
composer require symfony/http-client
composer require --dev symfony/ux-toolkit
for recipe in button badge textarea; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```

Le bundle lit le sous-répertoire des composants dans la configuration du Toolkit ; `phil_conversation.kit_subdirectory`
en nomme un autre.

## Les ressources

Avec AssetMapper et le bundle Stimulus, le contrôleur qui charge les nouveaux messages d'une conversation ouverte est
servi sans étape de construction sous `@phil/conversation-bundle`. Il n'est employé que lorsque
[le temps réel](integrations.md#temps-réel) est activé.
