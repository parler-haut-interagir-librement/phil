<!-- phil-dev source-sha256=645f7cb47ecb6c1d67ac998a2c710d212cfb66e1b3fa79632438711ecb991ef8 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `UserLists` | Le service : `create()`, `update()`, `delete()`, `get()`, `listsOf()`, `sharedListsOf()`, `memberCounts()`, `add()`, `addMany()`, `remove()`, `members()`, `recipientsOf()`, `listsContaining()`, `exclusiveMembersOf()`, `exportOf()`, `forgetMember()`. |
| `ListDefinition` | Ce qu'un membre demande d'une liste : titre, description, visibilité, exclusive, réponses ; `fromArray()`, `toArray()`. |
| `UserList` | Une liste tenue : identifiant, propriétaire, définition, moments de création et de modification ; `isShared()`, `isVisibleTo()`, `withDefinition()`, `toArray()`. |
| `Visibility` | Privée ou partagée. |
| `RepliesPolicy` | Les réponses que montre le fil de la liste : à quiconque est suivi, entre membres de la liste, ou aucune. |
| `Identifier` | Les vérifications des membres et des identifiants de liste. |
| `Contract\MembershipPolicyInterface`, `AnyMemberPolicy` | Si un propriétaire peut mettre un membre sur ses listes ; tout le monde par défaut. |
| `Contract\UserListsStoreInterface`, `InMemoryUserListsStore` | Où sont gardées les listes et leurs membres, les bornes tenues d'un seul geste avec les écritures. |
| `Dbal\DbalUserListsStore` | Le magasin sur Doctrine DBAL : trois tables, `configureSchema()`, les bornes tenues sous des verrous de ligne. |
| `Event\ListCreated`, `Event\ListUpdated`, `Event\ListDeleted` | Déclenchés après qu'une liste est créée, modifiée ou supprimée, aux seuls identifiants. |
| `Event\MemberAdded`, `Event\MemberRemoved` | Déclenchés après qu'un membre est mis sur une liste ou retiré, aux seuls identifiants. |
| `Exception\UserListsExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidUserList` | Un membre, un identifiant de liste, un titre, une description ou un tableau refusé ; le propriétaire mis sur sa propre liste. |
| `Exception\ListNotFound` | Aucune liste sous cet identifiant, ou la liste privée d'un autre, ou une liste dont le membre n'est pas propriétaire. |
| `Exception\ListLimitReached` | Le plus de listes pour un membre, de membres pour une liste, ou de membres pour un appel. |
| `Exception\MemberRefused` | La règle d'ajout a refusé un membre, sans raison. |
