<!-- phil-dev source-sha256=6da4c4555736fdf6f4d425b47cc163c71f5647a117d4ee2642d343c96b3002fc -->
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
| `issuer` | chaîne, 191, null | Le vérificateur ou le porte-parole qui l'a donnée ; null pour une preuve, ou une fois oublié |
| `issued_at`, `checked_at` | `datetime_utc_immutable` | Quand elle a été émise, et quand sa preuve a été lue la dernière fois |
| `proof` | chaîne, 2048, null | Où la preuve a été lue : l'adresse du profil d'un lien, la preuve d'un domaine |
| `revoked_at` | `datetime_utc_immutable`, null | Quand elle a été révoquée |
| `revoked_by` | chaîne, 191, null | Le membre qui l'a révoquée, null quand la bibliothèque ou son sujet l'a fait |
| `revocation_reason` | texte, null | Pourquoi |

Ses index : `standing_key`, unique ; le sujet et ses marques dans l'ordre ; le genre et la révocation ; le genre et la
dernière vérification, pour les revérifications ; l'émetteur ; le membre qui a révoqué.

`phil_verification_challenges` tient les défis de domaine qui attendent, un par sujet et par domaine, sa clé primaire :
le nom de la preuve, son jeton, quand il a commencé et jusqu'à quand il attend.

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

## Défis

Un nouveau défi pour le même sujet et le même domaine remplace le précédent, et un domaine prouvé retire son défi. Un
défi expiré n'est jamais accepté, mais reste dans la table jusqu'à ce que l'un de ces cas arrive ou que son sujet soit
effacé.

## Vie privée

Avec phil/privacy-bundle, le module `verification_marks` répond aux demandes d'un membre :

- l'export donne chaque marque sur le membre, en vigueur et révoquée, et chaque marque qu'il a émise ou révoquée, comme
  les écrit `Mark::toArray()` ;
- l'effacement retire les marques sur le membre et ses défis, puis retire son nom des marques qu'il a émises ou
  révoquées ; le rapport dit `deleted` pour les deux premiers et `anonymised` pour le dernier. Le relancer ne trouve
  rien de plus et rapporte la même chose.

Quand une organisation ou un autre sujet est supprimé, l'application appelle `VerificationMarks::forgetSubject()`.
