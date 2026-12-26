# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\CuratedListsBundle\PhilCuratedListsBundle` | The bundle: its configuration `phil_curated_lists` and its services. |
| `Phil\CuratedListsBundle\Application\Contract\CurrentMemberInterface` | Port: the signed-in member of the pages. |
| `Phil\CuratedListsBundle\Application\Contract\MemberDirectoryInterface` | Port: the names and the profiles of the members, 200 at most per call. |
| `Phil\CuratedListsBundle\Application\Contract\MemberFinderInterface` | Port: the member an owner names to invite them to curate a list. |
| `Phil\CuratedListsBundle\Application\MemberCard` | A member as the pages show them: a name and the address of a profile. |
| `Phil\CuratedListsBundle\Application\Link` | The check of the addresses the pages link: a path of the site or an http(s) address. |
| `Phil\CuratedListsBundle\Application\ListAdditions` | One item put on several lists at once, or on a new one. |
| `Phil\CuratedListsBundle\Application\Exception\MemberNotIdentified` | Someone is signed in under a name no member can have. |
| `Phil\CuratedListsBundle\Infrastructure\Http\ListsController` | The member's lists, the invitations they answer and the form of a new one. |
| `Phil\CuratedListsBundle\Infrastructure\Http\ListController` | A list, its entries, its collaborators, the members invited and the forms that change it. |
| `Phil\CuratedListsBundle\Infrastructure\Http\EntryController` | An entry: its note, its place and its removal. |
| `Phil\CuratedListsBundle\Infrastructure\Http\AddToListController` | The page "Add to a list". |
| `Phil\CuratedListsBundle\Infrastructure\Http\ListsOfItemController` | The page "In these lists". |
| `Phil\CuratedListsBundle\Infrastructure\Http\ExportController` | A list as a Markdown or OPML attachment. |
| `Phil\CuratedListsBundle\Infrastructure\Http\Pages` | What the pages share: who reads them, the CSRF check, the names, the rendering. |
| `Phil\CuratedListsBundle\Infrastructure\Http\ListForm` | The form of a list, read into a `ListDefinition`. |
| `Phil\CuratedListsBundle\Infrastructure\Http\Exception\ChangeRefused` | A form shown again, with the reason. |
| `Phil\CuratedListsBundle\Infrastructure\Security\CurrentMember` | The default `CurrentMemberInterface`: the user identifier of the security token. |
| `Phil\CuratedListsBundle\Infrastructure\Twig\CuratedListsExtension` | The Twig functions `curated_lists_containing(type, item, viewer)`, the lists that hold an item, and `curated_lists_public_of(member)`, the public lists of a member. |
| `Phil\CuratedListsBundle\Infrastructure\Policy\TrustPrivilegePolicy` | The policy `trust_privilege`, on `TrustLevels` of phil/trust-levels. |
| `Phil\CuratedListsBundle\Infrastructure\Doctrine\CuratedListsSchemaListener` | Adds the tables to the schema the ORM generates for their connection. |
| `Phil\CuratedListsBundle\Infrastructure\Privacy\CuratedListsPrivacy` | The curated lists' part of an export or an erasure of phil/privacy-bundle, module `curated_lists`. |
| `Phil\CuratedListsBundle\Infrastructure\DependencyInjection\RequirementsPass` | Stops the build when `trust_privilege` has no trust levels to read. |

## Services

| Service | Public | What it is |
|---|---|---|
| `Phil\CuratedLists\CuratedLists` | yes | The library's service, on the store, Symfony's clock and event dispatcher, and the contribution policy. |
| `Phil\CuratedLists\Contract\CuratedListsStoreInterface` | yes | Alias of `DbalCuratedListsStore`, or of `InMemoryCuratedListsStore`. |
| `Phil\CuratedLists\Contract\ContributionPolicyInterface` | no | Alias of `CuratorsOnlyPolicy`, `AnyMemberPolicy`, `TrustPrivilegePolicy` or `contribution.service`. |
| `Phil\CuratedLists\Export\MarkdownExport`, `Phil\CuratedLists\Export\OpmlExport` | yes | The exports, with `item_presenter`. |
