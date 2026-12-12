<!-- phil-dev source-sha256=bc689a77e509351510577b7f72bf09afd93f1f6712a54b33ce38369a46d8a673 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/user-lists` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `UserLists`, le service : `create()`, `update()`, `delete()`, `get()`, `listsOf()`, `sharedListsOf()`,
  `memberCounts()`, `add()`, `addMany()`, `remove()`, `members()`, `recipientsOf()`, `listsContaining()`,
  `exclusiveMembersOf()`, `exportOf()` et `forgetMember()` ; cent listes par membre, 5 000 membres par liste, cent
  membres par appel, tous ou aucun.
- `ListDefinition` : un titre de 1 à 100 caractères sur une ligne, une description d'au plus 500 caractères, une
  visibilité, le fait que la liste soit exclusive, et les réponses que montre son fil ; `fromArray()` la lit
  strictement, `toArray()` la rend.
- `Visibility` (privée, par défaut, ou partagée) et `RepliesPolicy` (suivis, liste, par défaut, ou aucune).
- `UserList`, une liste tenue : son identifiant, un ULID, son propriétaire, sa définition, quand elle a été créée et
  modifiée pour la dernière fois ; `isShared()`, `isVisibleTo()`, `withDefinition()`, `toArray()`.
- Une liste privée d'un autre se lit comme une liste qui n'existe pas : `Exception\ListNotFound` dans les deux cas.
- `Contract\MembershipPolicyInterface`, consultée avant chaque membre mis sur une liste, et `AnyMemberPolicy`, la
  règle par défaut ; `Exception\MemberRefused` ne donne aucune raison.
- `Contract\UserListsStoreInterface` et `InMemoryUserListsStore` ; le magasin tient les bornes, comptant et écrivant
  d'un seul geste : `add()` refuse une liste au-delà de la borne du propriétaire, `addMembers()` un lot au-delà de
  celle de la liste, et rend les membres qu'il a mis, les seuls annoncés.
- `Dbal\DbalUserListsStore`, le magasin sur Doctrine DBAL (suggéré) : trois tables ajoutées par `configureSchema()`,
  des identifiants comparés octet par octet, les membres d'une liste ajoutés sous un verrou de sa ligne, les listes
  d'un propriétaire créées sous un verrou de la ligne du propriétaire, dès la première ; testé sur SQLite, MySQL et
  PostgreSQL, avec deux connexions simultanées sur les serveurs.
- `Identifier`, les vérifications des membres et des identifiants de liste.
- Les événements `ListCreated`, `ListUpdated`, `ListDeleted`, `MemberAdded` et `MemberRemoved`, aux seuls
  identifiants.
- Les exceptions `InvalidUserList`, `ListNotFound`, `ListLimitReached` et `MemberRefused`, sous
  `Exception\UserListsExceptionInterface`.
- La cible de fuzz `list-definition` et le banc `UserListsBench`.
- La documentation du stockage, `doc/storage.md`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
