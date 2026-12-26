<!-- phil-dev source-sha256=fca5732ce5e4f6dfb474fadad9d5c3b351a52e3913795bc7306c527aa805aa3c -->
# Stockage

Un `Contract\TupleStore` conserve les tuples. Il ne retourne jamais un tuple expiré selon sa propre horloge, borne
chaque lecture par la limite qu'on lui donne, et laisse les règles du modèle à `RelationWriter`. Chaque appel agit dans la partition que nomme sa
`Contract\TupleScope`, et dans aucune autre : voir [Partitions](partitions.md).

| Méthode | Fait |
|---|---|
| `update($delete, $write)` | Supprime puis écrit, d'un seul coup ou pas du tout. |
| `replace($object, $clear, $write)` | Vide des relations d'un objet, entières ou pour certains types de sujets, puis écrit ; les remplacements d'un même objet s'attendent l'un l'autre. |
| `matching($object, $relations, $subjects)` | Les tuples d'un objet parmi certaines relations et certains sujets, exactement. |
| `subjects($object, $relation, $limit, $setsOnly)` | Les tuples d'une relation sur un objet, ordonnés par sujet. |
| `objects($kind, $relation, $subject, $limit)` | Les tuples d'une relation donnée à un sujet, sur des objets d'un type, ordonnés par objet. |
| `forget($object)` | Supprime chaque tuple sur un objet et donné à lui : une ressource supprimée, un membre effacé. |
| `purgeExpired()` | Supprime les tuples expirés de la partition. |

## En mémoire

`InMemoryTupleStore` conserve les tuples dans un tableau, pour les tests et un seul processus, ordonnés comme le
magasin en base de données les ordonne, chaque partition à part. Ils sont perdus avec l'objet.

## Dans une base de données

`Dbal\DbalTupleStore` les conserve dans une table d'une connexion Doctrine DBAL, sur PostgreSQL, MySQL, MariaDB ou
SQLite.

| Colonne | Type |
|---|---|
| `scope` | `VARCHAR(128)`, la partition ; vide, sa valeur par défaut, pour la partition par défaut |
| `object_kind`, `relation`, `subject_kind`, `subject_relation` | `VARCHAR(64)` ; `subject_relation` est vide pour un sujet qui est un objet ou tous les objets |
| `object_id`, `subject_id` | `VARCHAR(255)` ; `*` pour tous les objets d'un type |
| `expires_at` | `BIGINT`, un horodatage Unix, ou null |

| Index | Colonnes | Sert |
|---|---|---|
| Clé primaire | `scope`, `object_kind`, `object_id`, `relation`, `subject_kind`, `subject_id`, `subject_relation` | Une vérification : les tuples d'un objet. |
| `<table>_subject` | `scope`, `subject_kind`, `subject_id`, `subject_relation`, `object_kind`, `relation` | Une liste, et l'oubli d'un membre. |
| `<table>_expires_at` | `scope`, `expires_at` | La purge. |

La table est `phil_relation_tuple`, ou le troisième argument du constructeur : jusqu'à 63 lettres minuscules, chiffres
ou `_`, sans commencer par un chiffre. Le quatrième argument, `scope`, est la `TupleScope` ; `SinglePartition` par défaut.
**Les identifiants se comparent octet par octet** : les colonnes de texte prennent une collation binaire qui ne
complète pas par des espaces — `utf8mb4_0900_bin` sur MySQL 8, `utf8mb4_nopad_bin` sur MariaDB, `ascii_bin` pour les
noms de types et de relations, que leur règle garde en ASCII minuscule sans espace — et la collation `C` sur PostgreSQL,
de sorte que `member:Ann` n'est jamais `member:ann` ni `member:Ann ` ; `utf8mb4_0900_bin` demande MySQL
8.0.17 ou suivant. Chaque lecture ne garde en outre que les lignes dont la partition et les identifiants sont
ceux demandés, octet par octet, de sorte qu'une table restée sous une collation qui confond la casse ou complète
n'applique jamais un tuple à une autre ressource ; une écriture ou une suppression sur une telle table atteint encore
les identifiants qu'elle confond, jusqu'à la mise à niveau de la table. Sur MySQL, la clé primaire contient au plus
2 808 octets, dans les 3 072 que peut contenir une clé d'index.

Chaque instruction commence par `scope = ?`, la partition de l'appel. Une mise à jour est une transaction : chaque tuple
supprimé ou écrit est d'abord supprimé par sa clé, puis chaque tuple à écrire est inséré.
Un remplacement retient d'abord son objet jusqu'à la fin de la transaction : il insère puis supprime une ligne dont la
relation est vide, ce qu'aucun tuple n'a, et la clé primaire fait attendre tout autre remplacement de cet objet, même
quand l'objet n'a aucun tuple. Dans une transaction de l'application, l'attente dure jusqu'à la fin de celle-ci ; sous
`REPEATABLE READ` sur PostgreSQL, il ne supprime encore que ce que voit son instantané : gardez-y le niveau d'isolation
par défaut. `matching()` lit au plus 256 relations et 256 sujets. Chaque lecture ajoute
`expires_at IS NULL OR expires_at > ?`, la seconde de l'horloge.

## Le schéma

`configureSchema()` ajoute la table à un schéma qui en est dépourvu. `Dbal\TupleSchemaListener`, sur l'événement
`postGenerateSchema` de l'ORM, l'ajoute au schéma que l'ORM génère pour la connexion du magasin, de sorte que
`doctrine:migrations:diff` écrit la migration qui la crée, ou qui met une table plus ancienne à cette version. Sans l'ORM,
`schemaUpdate()` donne les instructions qui créent la table, modifient une table plus ancienne, ou rien quand elle est à
jour. Voir [Mise à niveau depuis 0.1](partitions.md#mise-à-niveau-depuis-01).

### Mise à niveau depuis 0.2

Sur MySQL et MariaDB, la migration, ou `schemaUpdate()`, fait passer la collation de `scope`, `object_id` et
`subject_id` de `utf8mb4_bin` à celle ci-dessus. Sous `utf8mb4_bin`, deux clés ne pouvaient différer par des espaces
finales seulement : le changement ne peut échouer sur des doublons. Une permission écrite pour `doc:1 ` alors qu'il en
existait une pour `doc:1` l'a remplacée, et inversement : listez les lignes dont les identifiants finissent par une
espace, et écrivez de nouveau les permissions que leurs propriétaires voulaient.

### Mise à niveau vers 0.3

La table ne change pas. Un magasin de l'application implémente `replace()` : dans une seule transaction, retenir
l'objet, même sans tuple, supprimer ce que le magasin contient à ce moment, puis écrire. Avant la mise à niveau,
cherchez les tuples dont le modèle n'accepte plus le type : ils cessent de compter, ce qui ferme un accès, ou en ouvre
un quand ils étaient sur une relation que soustrait un `exclusion()`. Une liste dont un objet dépasse le budget est
maintenant incomplète au lieu de lever une exception : lisez `complete`.

## La purge

Les tuples expirés ne sont jamais lus, mais restent dans la table jusqu'à ce que `purgeExpired()` les supprime, dans la partition de
l'appel ; une tâche planifiée l'appelle pour chaque partition, dont la commande `phil:access:purge` de
`phil/access-bundle`.

## Longues listes

Une vérification lit par la clé primaire ; une liste, par l'index des sujets, au plus la limite demandée plus un par
lecture. Une longue liste de documents partagés avec un membre, ou de membres d'un groupe, n'est jamais chargée en
entier.
