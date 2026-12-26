<!-- phil-dev source-sha256=901d56cf0cadb77012d54dc03569111408a0f5959b74f9cc9c36c17b0e063505 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/curated-lists` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est 0.3.0-alpha.

### Ajouté

- `inviteCollaborator()`, `invitationsOf()`, `acceptInvitation()` et `declineInvitation()` : un membre tient une liste une
  fois qu'il a accepté. D'ici là, il n'a aucun droit sur elle, et une liste privée se lit encore comme absente.
- `CuratedList::$invited`, les membres qui n'ont pas répondu, `withInvited()`, et `invited` dans `toArray()`, donc dans les
  `lists` de `exportOf()`.
- Les événements `CollaboratorInvited` et `InvitationRemoved`, une invitation déclinée ou annulée.

### Modifié

- **Rupture** : `CuratedLists::addCollaborator()` disparaît : `inviteCollaborator()` la remplace, et le membre répond.
- **Rupture** : `CuratedListsStoreInterface` perd `addCollaborator()` et gagne `invite()`, `acceptInvitation()`,
  `removeInvitation()` et `listsWithInvitation()` ; sa `removeCollaborator()` laisse une invitation en place.
- `CollaboratorAdded` est déclenché quand le membre accepte, et non plus quand le propriétaire le nomme.
- `removeCollaborator()` permet aussi au propriétaire d'annuler une invitation.
- `DbalCuratedListsStore` garde le moment d'une invitation dans une nouvelle colonne, `invited_at`, de
  `phil_curated_list_collaborator` ; `configureSchema()` l'ajoute à une table qui ne l'a pas.
- Les vingt collaborateurs d'une liste sont comptés avec les membres invités, et viennent dans l'ordre où ils ont accepté.

### À faire en montant de version

- Créez et lancez une migration pour la nouvelle colonne avant que le nouveau code ne serve des requêtes : voir « Monter
  depuis la 0.2 » dans [doc/fr/storage.md](doc/fr/storage.md). Les collaborateurs d'aujourd'hui le restent.
- Appelez `inviteCollaborator()`, et donnez au membre une page qui montre `invitationsOf()` et lui permet de répondre.
- Écoutez `CollaboratorInvited` pour prévenir un membre qu'il est invité, là où vous écoutiez `CollaboratorAdded`.

## Non publié

La prochaine version est 0.2.0-alpha.

### Modifié

- **Rupture** : `Entry::withNote()` prend en troisième argument le membre qui écrit la note. `Entry` a une dernière
  propriété, `noteBy`, et un magasin à vous la garde avec la note.
- `DbalCuratedListsStore` garde l'auteur d'une note dans une nouvelle colonne, `note_by`, de
  `phil_curated_list_entry` ; `configureSchema()` l'ajoute à une table qui ne l'a pas.
- `forgetMember()` vide aussi les notes que le membre a écrites sur les entrées des autres.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- `exportOf()` donnait à un membre les notes qu'un autre avait écrites sur les entrées ajoutées autrefois à une liste,
  même après son départ. Une telle entrée vient maintenant sans sa `note`, comme celle dont le magasin ne connaît pas
  l'auteur de la note.

### À faire en montant de version

- Créez et lancez une migration pour la nouvelle colonne : voir « Monter depuis la 0.1 » dans
  [doc/fr/storage.md](doc/fr/storage.md).
- Lisez `note` comme facultative dans les `contributions` de `exportOf()`.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `CuratedLists`, le service : `create()`, `update()`, `delete()`, `get()`, `listsOf()`, `publicListsOf()`,
  `listsCuratedBy()`, `listsContaining()`, `addCollaborator()`, `removeCollaborator()`, `add()`, `annotate()`,
  `remove()`, `move()`, `entries()`, `entryOf()`, `exportOf()`, `forgetMember()` et `forgetItem()` ; deux cents
  listes par membre, vingt collaborateurs et 1 000 entrées par liste.
- `ListDefinition` : un titre de 1 à 100 caractères sur une ligne, une description d'au plus 1 000 caractères, un
  accès et le fait que la liste soit classée ; `fromArray()` la lit strictement, `toArray()` la rend.
- `Access` : privée, par défaut, fermée ou ouverte.
- `CuratedList`, une liste tenue : son identifiant, un ULID, son propriétaire, sa définition, ses collaborateurs, quand
  elle a été créée et modifiée pour la dernière fois ; `isCurator()`, `isPublic()`, `isVisibleTo()`,
  `withDefinition()`, `withCollaborators()`, `toArray()`.
- `Entry`, un élément sur une liste avec une note d'au plus 1 000 caractères, qui l'a ajouté et quand ; `note()`,
  `withNote()`, `toArray()`.
- `ItemRef`, un élément de l'application par son type et son identifiant, jamais copié ; `key()`, `equals()`.
- Une liste privée dont le membre n'est pas curateur se lit comme une liste qui n'existe pas : `Exception\ListNotFound`
  dans les deux cas.
- `Contract\ContributionPolicyInterface`, consultée avant qu'un membre qui n'est pas curateur d'une liste ouverte y
  ajoute, et `CuratorsOnlyPolicy`, la règle par défaut, qui refuse tout membre qui n'est pas curateur de la liste tant
  que l'application ne branche pas sa règle ; `AnyMemberPolicy` laisse ajouter tout membre, à dessein ;
  `Exception\ContributionRefused` ne donne aucune raison.
- `Export\MarkdownExport` et `Export\OpmlExport`, avec `Contract\ItemPresenterInterface` et `ItemView`, le libellé et
  l'adresse web d'un élément, rendus sûrs.
- `Contract\CuratedListsStoreInterface` et `InMemoryCuratedListsStore` ; le magasin tient les bornes, comptant et
  écrivant d'un seul geste : `add()`, `addEntry()` et `addCollaborator()` refusent ce qui dépasserait une borne,
  `addEntry()` un élément déjà sur la liste, et `update()` n'écrit que la définition, gardant un collaborateur ajouté
  entre-temps.
- `Dbal\DbalCuratedListsStore`, le magasin sur Doctrine DBAL (suggéré) : quatre tables ajoutées par
  `configureSchema()`, une clé unique sur la liste et l'élément, des identifiants comparés octet par octet, les entrées
  et les collaborateurs ajoutés sous un verrou de la ligne de la liste, les listes d'un propriétaire créées sous un
  verrou de la ligne du propriétaire, dès la première ; testé sur SQLite, MySQL et PostgreSQL, avec deux connexions
  simultanées sur les serveurs.
- La documentation du stockage, `doc/storage.md`.
- `Identifier`, les vérifications des membres et des identifiants de liste et d'entrée.
- Les événements `ListCreated`, `ListUpdated`, `ListDeleted`, `CollaboratorAdded`, `CollaboratorRemoved`,
  `EntryAdded`, `EntryUpdated` et `EntryRemoved`, aux seuls identifiants.
- Les exceptions `InvalidCuratedList`, `ListNotFound`, `EntryNotFound`, `ListLimitReached` et `ContributionRefused`,
  sous `Exception\CuratedListsExceptionInterface`.
- Les cibles de fuzz `curated-list-definition` et `curated-markdown-export`, et le banc `CuratedListsBench`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
