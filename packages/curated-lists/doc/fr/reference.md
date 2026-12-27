<!-- phil-dev source-sha256=54e10e4a78713066c1a01b0d29b4a697fab44d6430ca207a44b6be36dd4119f8 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `CuratedLists` | Le service : `create()`, `update()`, `delete()`, `get()`, `listsOf()`, `publicListsOf()`, `listsCuratedBy()`, `invitationsOf()`, `listsContaining()`, `inviteCollaborator()`, `acceptInvitation()`, `declineInvitation()`, `removeCollaborator()`, `add()`, `annotate()`, `remove()`, `move()`, `entries()`, `entryOf()`, `exportOf()`, `forgetMember()`, `forgetItem()`. |
| `ListDefinition` | Ce qu'un membre demande d'une liste : titre, description, accès, classée ; `fromArray()`, `toArray()`. |
| `CuratedList` | Une liste tenue : identifiant, propriétaire, définition, collaborateurs, membres invités, moments de création et de modification ; `isCurator()`, `isPublic()`, `isVisibleTo()`, `withDefinition()`, `withCollaborators()`, `withInvited()`, `toArray()`. |
| `Access` | Privée, fermée ou ouverte. |
| `Entry` | Un élément sur une liste : identifiant, liste, élément, note et qui l'a écrite (`noteBy`), qui l'a ajouté, moments d'ajout et de modification ; `note()`, `withNote()`, `toArray()`. |
| `ItemRef` | Un élément de l'application par son type et son identifiant ; `key()`, `equals()`. |
| `ItemView` | Comment un export montre un élément : un libellé rendu sûr et une adresse web absolue. |
| `Identifier` | Les vérifications des membres et des identifiants de liste et d'entrée. |
| `Contract\ContributionPolicyInterface`, `CuratorsOnlyPolicy`, `AnyMemberPolicy` | Si un membre qui n'est pas curateur d'une liste ouverte peut y ajouter : personne par défaut, tout le monde sous `AnyMemberPolicy`. |
| `Contract\ItemPresenterInterface` | Comment l'application montre un élément dans un export, ou le laisse de côté. |
| `Contract\CuratedListsStoreInterface`, `InMemoryCuratedListsStore` | Où sont gardées les listes et leurs entrées, les bornes tenues d'un seul geste avec les écritures. |
| `Dbal\DbalCuratedListsStore` | Le magasin sur Doctrine DBAL : quatre tables, `configureSchema()`, les bornes tenues sous des verrous de ligne. |
| `Export\MarkdownExport`, `Export\OpmlExport` | Une liste en document CommonMark ou en plan OPML 2.0. |
| `Event\ListCreated`, `Event\ListUpdated`, `Event\ListDeleted` | Déclenchés après qu'une liste est créée, modifiée ou supprimée, aux seuls identifiants. |
| `Event\CollaboratorAdded`, `Event\CollaboratorRemoved` | Déclenchés après qu'un membre a accepté une invitation, ou qu'un collaborateur est retiré, aux seuls identifiants. |
| `Event\CollaboratorInvited`, `Event\InvitationRemoved` | Déclenchés après qu'un membre est invité, ou qu'une invitation est déclinée ou annulée, aux seuls identifiants. |
| `Event\EntryAdded`, `Event\EntryUpdated`, `Event\EntryRemoved` | Déclenchés après qu'une entrée est ajoutée, annotée ou déplacée, ou retirée, aux seuls identifiants. |
| `Exception\CuratedListsExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidCuratedList` | Un membre, un identifiant, un élément, un titre, une description, une note, une place ou un tableau refusé ; un élément déjà sur la liste ; le propriétaire nommé collaborateur. |
| `Exception\ListNotFound` | Aucune liste sous cet identifiant, une liste privée dont le membre n'est pas curateur, ou une liste dont il n'est pas propriétaire. |
| `Exception\EntryNotFound` | Aucune entrée sous cet identifiant sur la liste. |
| `Exception\ListLimitReached` | Le plus de listes pour un membre, d'entrées, ou de collaborateurs et de membres invités, pour une liste. |
| `Exception\ContributionRefused` | Le membre voit la liste mais ne peut pas lui faire cela, sans raison. |
