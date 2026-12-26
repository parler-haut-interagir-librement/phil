# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\UserListsBundle\PhilUserListsBundle` | The bundle: its configuration `phil_user_lists` and its services. |
| `Phil\UserListsBundle\Application\AllMembershipRules` | The configured rules together: a member goes on a list when every rule allows it. |
| `Phil\UserListsBundle\Application\FollowedPolicy` | The rule `followed`, on the application's `FollowedMembersInterface`. |
| `Phil\UserListsBundle\Application\Contract\FollowedMembersInterface` | Port: whom a member follows. |
| `Phil\UserListsBundle\Application\Contract\CurrentMemberInterface` | Port: the signed-in member of the pages. |
| `Phil\UserListsBundle\Application\Contract\MemberDirectoryInterface` | Port: the names and the profiles of the members, 200 at most per call. |
| `Phil\UserListsBundle\Application\Contract\ListFeedInterface` | Port: what the members of a list published. |
| `Phil\UserListsBundle\Application\MemberCard` | A member as the pages show them: a name and the address of a profile. |
| `Phil\UserListsBundle\Application\ListFeedQuery` | What a page of a feed asks: the viewer, the list, its members, the cursor and the limit. |
| `Phil\UserListsBundle\Application\ListFeedPage` | A page of a feed, and the cursor of the next one. |
| `Phil\UserListsBundle\Application\ListFeedItem` | What a member published: its author, address, title, instant and excerpt. |
| `Phil\UserListsBundle\Application\Link` | The check of the addresses the pages link: a path of the site or an http(s) address. |
| `Phil\UserListsBundle\Application\ListChoices` | On which of their lists an owner has a member, chosen at once. |
| `Phil\UserListsBundle\Application\Exception\MemberNotIdentified` | Someone is signed in under a name no member can have. |
| `Phil\UserListsBundle\Infrastructure\Http\ListsController` | The member's lists and the form of a new one. |
| `Phil\UserListsBundle\Infrastructure\Http\ListController` | A list, its members and the forms that change it. |
| `Phil\UserListsBundle\Infrastructure\Http\AddToListsController` | The page "Add to lists". |
| `Phil\UserListsBundle\Infrastructure\Http\ListFeedController` | The feed of a list. |
| `Phil\UserListsBundle\Infrastructure\Http\ExportController` | The lists as JSON, the members of a list as CSV. |
| `Phil\UserListsBundle\Infrastructure\Http\Pages` | What the pages share: who reads them, the CSRF check, the names, the rendering. |
| `Phil\UserListsBundle\Infrastructure\Http\ListForm` | The form of a list, read into a `ListDefinition`. |
| `Phil\UserListsBundle\Infrastructure\Http\Exception\ChangeRefused` | A form shown again, with the reason. |
| `Phil\UserListsBundle\Infrastructure\Security\CurrentMember` | The default `CurrentMemberInterface`: the user identifier of the security token. |
| `Phil\UserListsBundle\Infrastructure\Twig\UserListsExtension` | The Twig function `user_lists_shared(member)`: the lists a member shared. |
| `Phil\UserListsBundle\Infrastructure\Doctrine\ListPresence` | On how many lists of other members someone is, for their export. |
| `Phil\UserListsBundle\Infrastructure\Policy\NotBlockedPolicy` | The rule `not_blocked`, on `UserBlocks` of phil/user-blocks. |
| `Phil\UserListsBundle\Infrastructure\Doctrine\UserListsSchemaListener` | Adds the tables to the schema the ORM generates for their connection. |
| `Phil\UserListsBundle\Infrastructure\Privacy\UserListsPrivacy` | The lists' part of an export or an erasure of phil/privacy-bundle, module `user_lists`. |
| `Phil\UserListsBundle\Infrastructure\DependencyInjection\RequirementsPass` | Stops the build when the bundle of a named rule is missing; the default rule leaves instead. |

## Services

| Service | Public | What it is |
|---|---|---|
| `Phil\UserLists\UserLists` | yes | The library's service, on the store, Symfony's clock and event dispatcher, and the rules. |
| `Phil\UserLists\Contract\UserListsStoreInterface` | yes | Alias of `DbalUserListsStore`, or of `InMemoryUserListsStore`. |
| `Phil\UserLists\Contract\MembershipPolicyInterface` | no | Alias of the rules, or of `membership.policy` when it is set; absent when the rules are empty. |
