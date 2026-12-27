<!-- phil-dev source-sha256=1d9c82f016727057c2768a119c3c607c4e3d50e4ab928728d00bbbde9c97e689 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\CuratedListsBundle\PhilCuratedListsBundle` | Le bundle : sa configuration `phil_curated_lists` et ses services. |
| `Phil\CuratedListsBundle\Application\Contract\CurrentMemberInterface` | Port : le membre connecté des pages. |
| `Phil\CuratedListsBundle\Application\Contract\MemberDirectoryInterface` | Port : le nom et le profil des membres, 200 au plus par appel. |
| `Phil\CuratedListsBundle\Application\Contract\MemberFinderInterface` | Port : le membre que nomme un propriétaire pour l'inviter à tenir une liste. |
| `Phil\CuratedListsBundle\Application\MemberCard` | Un membre tel que les pages le montrent : un nom et l'adresse d'un profil. |
| `Phil\CuratedListsBundle\Application\Link` | Le contrôle des adresses que lient les pages : un chemin du site ou une adresse http(s). |
| `Phil\CuratedListsBundle\Application\ListAdditions` | Un élément mis dans plusieurs listes d'un coup, ou dans une nouvelle. |
| `Phil\CuratedListsBundle\Application\Exception\MemberNotIdentified` | Quelqu'un est connecté sous un nom qu'aucun membre ne peut avoir. |
| `Phil\CuratedListsBundle\Infrastructure\Http\ListsController` | Les listes du membre, les invitations auxquelles il répond et le formulaire d'une nouvelle. |
| `Phil\CuratedListsBundle\Infrastructure\Http\ListController` | Une liste, ses entrées, ses collaborateurs, les membres invités et les formulaires qui la changent. |
| `Phil\CuratedListsBundle\Infrastructure\Http\EntryController` | Une entrée : sa note, sa place et son retrait. |
| `Phil\CuratedListsBundle\Infrastructure\Http\AddToListController` | La page « Ajouter à une liste ». |
| `Phil\CuratedListsBundle\Infrastructure\Http\ListsOfItemController` | La page « Dans ces listes ». |
| `Phil\CuratedListsBundle\Infrastructure\Http\ExportController` | Une liste en pièce jointe Markdown ou OPML. |
| `Phil\CuratedListsBundle\Infrastructure\Http\Pages` | Ce que les pages partagent : qui les lit, le contrôle CSRF, les noms, le rendu. |
| `Phil\CuratedListsBundle\Infrastructure\Http\ListForm` | Le formulaire d'une liste, lu en un `ListDefinition`. |
| `Phil\CuratedListsBundle\Infrastructure\Http\Exception\ChangeRefused` | Un formulaire montré de nouveau, avec la raison. |
| `Phil\CuratedListsBundle\Infrastructure\Security\CurrentMember` | Le `CurrentMemberInterface` par défaut : l'identifiant d'utilisateur du jeton de sécurité. |
| `Phil\CuratedListsBundle\Infrastructure\Twig\CuratedListsExtension` | Les fonctions Twig `curated_lists_containing(type, item, viewer)`, les listes qui contiennent un élément, et `curated_lists_public_of(member)`, les listes publiques d'un membre. |
| `Phil\CuratedListsBundle\Infrastructure\Policy\TrustPrivilegePolicy` | La règle `trust_privilege`, sur `TrustLevels` de phil/trust-levels. |
| `Phil\CuratedListsBundle\Infrastructure\Doctrine\CuratedListsSchemaListener` | Ajoute les tables au schéma que génère l'ORM pour leur connexion. |
| `Phil\CuratedListsBundle\Infrastructure\Privacy\CuratedListsPrivacy` | La part des listes thématiques dans un export ou un effacement de phil/privacy-bundle, module `curated_lists`. |
| `Phil\CuratedListsBundle\Infrastructure\DependencyInjection\RequirementsPass` | Arrête la construction quand `trust_privilege` n'a aucun niveau de confiance à lire. |

## Services

| Service | Public | Ce que c'est |
|---|---|---|
| `Phil\CuratedLists\CuratedLists` | oui | Le service de la librairie, sur le magasin, l'horloge et le répartiteur d'événements de Symfony, et la règle de contribution. |
| `Phil\CuratedLists\Contract\CuratedListsStoreInterface` | oui | Alias de `DbalCuratedListsStore`, ou d'`InMemoryCuratedListsStore`. |
| `Phil\CuratedLists\Contract\ContributionPolicyInterface` | non | Alias de `CuratorsOnlyPolicy`, `AnyMemberPolicy`, `TrustPrivilegePolicy` ou `contribution.service`. |
| `Phil\CuratedLists\Export\MarkdownExport`, `Phil\CuratedLists\Export\OpmlExport` | oui | Les exports, avec `item_presenter`. |
