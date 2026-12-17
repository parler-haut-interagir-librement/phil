<!-- phil-dev source-sha256=c099629eab6f19661f149860396f28f74a7dbc48b92ce0a8db48a5e6e4294f77 -->
# Stockage

## Les tables

`phil_verification_marks` tient chaque marque, en vigueur ou révoquée, une ligne chacune :

| Colonne | Type | Ce qu'elle tient |
|---|---|---|
| `id` | chaîne, 26 | Le ULID de la marque, sa clé primaire |
| `subject_type`, `subject_id` | chaîne, 32 et 191 | Le sujet de la marque |
| `kind` | chaîne, 16 | `link`, `domain`, `granted`, `membership` ou `automated` |
| `claim` | chaîne, 2048 | Ce qui a été vérifié : le site, le domaine, la déclaration, la clé de l'organisation, ou rien |
| `standing_key` | chaîne, 64, null | Un SHA-256 du sujet, du genre et de la déclaration tant que la marque vaut, null une fois révoquée |
| `standing_slot` | petit entier, null | La place, de 0 à 49, que la marque prend parmi les marques en vigueur de son sujet, null une fois révoquée |
| `issuer` | chaîne, 191, null | Le vérificateur ou le porte-parole qui l'a donnée ; null pour une preuve, ou une fois oublié |
| `issued_at`, `checked_at` | `datetime_utc_immutable` | Quand elle a été émise, et quand sa preuve a été lue la dernière fois |
| `proof` | chaîne, 2048, null | Où la preuve a été lue : l'adresse du profil d'un lien, la preuve d'un domaine |
| `revoked_at` | `datetime_utc_immutable`, null | Quand elle a été révoquée |
| `revoked_by` | chaîne, 191, null | Le membre qui l'a révoquée, null quand la bibliothèque ou son sujet l'a fait |
| `revocation_reason` | texte, null | Pourquoi |

Ses index : `standing_key`, unique ; le sujet et la place, unique ; le sujet et ses marques dans l'ordre ; le genre et
la révocation ; le genre et la dernière vérification, pour les revérifications ; l'émetteur ; le membre qui a révoqué.

`phil_verification_challenges` tient les défis de domaine qui attendent, un par sujet et par domaine, sa clé primaire :
le nom de la preuve, son jeton, quand il a commencé et jusqu'à quand il attend. Son expiration est indexée, pour la
purge.

Sur MySQL et MariaDB, les identifiants et les déclarations prennent la collation `utf8mb4_bin`, pour qu'ils se
comparent octet par octet, comme PostgreSQL et SQLite les comparent.

## Une marque en vigueur par déclaration

Toutes les plateformes laissent un index unique tenir plusieurs nulls : `standing_key`, rempli seulement tant que la
marque vaut, tient une seule marque en vigueur par sujet, genre et déclaration, quelle que soit la longueur de la
déclaration. De deux requêtes qui confirment le même site à la fois, la seconde rencontre l'index et reçoit
`StandingMarkExists`. L'`INSERT` tourne dans une transaction à lui — un point de sauvegarde quand celle de l'application
est ouverte —, pour que le refus n'interrompe pas la transaction de l'application sur PostgreSQL.

Les marques sont lues dans l'ordre où elles ont été émises, par instant puis par identifiant, un ULID qui croît avec le
temps. Une ligne que le bundle n'écrit jamais — un genre inconnu, un identifiant ou un instant mal formé — est refusée
par `StoredMarkUnreadable` plutôt que devinée.

Le rôle de l'application demande `SELECT`, `INSERT`, `UPDATE` et `DELETE` sur les deux tables.

## Cinquante marques en vigueur par sujet

La bibliothèque compte les marques en vigueur d'un sujet avant d'en donner une de plus, et refuse la cinquante et unième
par `MarkLimitReached` ; deux requêtes qui lisent le compte en même temps passeraient toutes deux. La table tient
elle-même la limite : une marque en vigueur prend la plus petite place de son sujet qu'aucune marque en vigueur ne
tient, de 0 à 49, et l'index unique du sujet et de la place refuse une seconde marque à une même place. Une requête qui
perd sa place au profit d'une autre essaie la place libre suivante, jamais une qu'elle a déjà essayée ; quand il n'en
reste aucune, elle reçoit aussi `MarkLimitReached`, et n'enregistre rien. Une marque révoquée rend sa place. Le magasin
seul écrit les places, de 0 à 49 : une ligne écrite à la main hors de cet intervalle n'est pas refusée par les
plateformes que DBAL prend en charge, qui ne gardent pas toutes une contrainte `CHECK` dans le schéma.

## Défis

Un nouveau défi pour le même sujet et le même domaine remplace le précédent, et un domaine prouvé retire son défi. Un
défi expiré n'est jamais accepté. Chaque tour de revérifications commence par retirer les défis dont l'expiration est
passée (`DbalVerificationMarksStore::purgeExpiredChallenges()`, par `ExpiredChallengesInterface`), qui nomment encore un
sujet et un domaine : avec `recheck.schedule`, la purge suit l'horaire, sinon chaque exécution de
`phil:verification-marks:recheck`. Le magasin `memory` les garde jusqu'à la fin du processus.

## Vie privée

Avec phil/privacy-bundle, le module `verification_marks` répond aux demandes d'un membre :

- l'export donne chaque marque sur le membre, en vigueur et révoquée, et chaque marque qu'il a émise ou révoquée, comme
  les écrit `Mark::toArray()` ;
- l'effacement retire les marques sur le membre et ses défis, puis retire son nom des marques qu'il a émises ou
  révoquées ; le rapport dit `deleted` pour les deux premiers et `anonymised` pour le dernier. Le relancer ne trouve
  rien de plus et rapporte la même chose.

Quand une organisation ou un autre sujet est supprimé, l'application appelle `VerificationMarks::forgetSubject()`.
