<!-- phil-dev source-sha256=66408094412a63fc0348c97ed2f51af26efadcb0ceccd459a4ff254c46e23768 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\UserListsBundle\PhilUserListsBundle` | Le bundle : sa configuration `phil_user_lists` et ses services. |
| `Phil\UserListsBundle\Application\AllMembershipRules` | Les règles configurées ensemble : un membre entre dans une liste quand chaque règle le permet. |
| `Phil\UserListsBundle\Application\FollowedPolicy` | La règle `followed`, sur le `FollowedMembersInterface` de l'application. |
| `Phil\UserListsBundle\Application\Contract\FollowedMembersInterface` | Port : qui un membre suit. |
| `Phil\UserListsBundle\Application\Contract\CurrentMemberInterface` | Port : le membre connecté des pages. |
| `Phil\UserListsBundle\Application\Contract\MemberDirectoryInterface` | Port : le nom et le profil des membres, 200 au plus par appel. |
| `Phil\UserListsBundle\Application\Contract\ListFeedInterface` | Port : ce que les membres d'une liste ont publié. |
| `Phil\UserListsBundle\Application\MemberCard` | Un membre tel que les pages le montrent : un nom et l'adresse d'un profil. |
| `Phil\UserListsBundle\Application\ListFeedQuery` | Ce que demande une page d'un fil : le lecteur, la liste, ses membres, le curseur et la limite. |
| `Phil\UserListsBundle\Application\ListFeedPage` | Une page d'un fil, et le curseur de la suivante. |
| `Phil\UserListsBundle\Application\ListFeedItem` | Ce qu'un membre a publié : son auteur, son adresse, son titre, son instant et un extrait. |
| `Phil\UserListsBundle\Application\Link` | Le contrôle des adresses que lient les pages : un chemin du site ou une adresse http(s). |
| `Phil\UserListsBundle\Application\ListChoices` | Dans lesquelles de ses listes un propriétaire a un membre, choisi d'un coup. |
| `Phil\UserListsBundle\Application\Exception\MemberNotIdentified` | Quelqu'un est connecté sous un nom qu'aucun membre ne peut avoir. |
| `Phil\UserListsBundle\Infrastructure\Http\ListsController` | Les listes du membre et le formulaire d'une nouvelle. |
| `Phil\UserListsBundle\Infrastructure\Http\ListController` | Une liste, ses membres et les formulaires qui la changent. |
| `Phil\UserListsBundle\Infrastructure\Http\AddToListsController` | La page « Ajouter aux listes ». |
| `Phil\UserListsBundle\Infrastructure\Http\ListFeedController` | Le fil d'une liste. |
| `Phil\UserListsBundle\Infrastructure\Http\ExportController` | Les listes en JSON, les membres d'une liste en CSV. |
| `Phil\UserListsBundle\Infrastructure\Http\Pages` | Ce que les pages partagent : qui les lit, le contrôle CSRF, les noms, le rendu. |
| `Phil\UserListsBundle\Infrastructure\Http\ListForm` | Le formulaire d'une liste, lu en un `ListDefinition`. |
| `Phil\UserListsBundle\Infrastructure\Http\Exception\ChangeRefused` | Un formulaire montré de nouveau, avec la raison. |
| `Phil\UserListsBundle\Infrastructure\Security\CurrentMember` | Le `CurrentMemberInterface` par défaut : l'identifiant d'utilisateur du jeton de sécurité. |
| `Phil\UserListsBundle\Infrastructure\Twig\UserListsExtension` | La fonction Twig `user_lists_shared(member)` : les listes qu'un membre partage. |
| `Phil\UserListsBundle\Infrastructure\Doctrine\ListPresence` | Dans combien de listes d'autres membres quelqu'un figure, pour son export. |
| `Phil\UserListsBundle\Infrastructure\Policy\NotBlockedPolicy` | La règle `not_blocked`, sur `UserBlocks` de phil/user-blocks. |
| `Phil\UserListsBundle\Infrastructure\Doctrine\UserListsSchemaListener` | Ajoute les tables au schéma que génère l'ORM pour leur connexion. |
| `Phil\UserListsBundle\Infrastructure\Privacy\UserListsPrivacy` | La part des listes dans un export ou un effacement de phil/privacy-bundle, module `user_lists`. |
| `Phil\UserListsBundle\Infrastructure\DependencyInjection\RequirementsPass` | Arrête la construction quand le bundle d'une règle nommée manque ; la règle par défaut s'efface plutôt. |

## Services

| Service | Public | Ce que c'est |
|---|---|---|
| `Phil\UserLists\UserLists` | oui | Le service de la librairie, sur le magasin, l'horloge et le répartiteur d'événements de Symfony, et les règles. |
| `Phil\UserLists\Contract\UserListsStoreInterface` | oui | Alias de `DbalUserListsStore`, ou d'`InMemoryUserListsStore`. |
| `Phil\UserLists\Contract\MembershipPolicyInterface` | non | Alias des règles, ou de `membership.policy` s'il est donné ; absent quand les règles sont vides. |
