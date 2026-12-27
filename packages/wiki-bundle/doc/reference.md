# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\WikiBundle\PhilWikiBundle` | The bundle: its configuration `phil_wiki`, its services and the mapping of its entities. |
| `Application\Pages` | Creating, editing, autosaving, restoring, renaming, moving, protecting, categorizing and deleting pages. |
| `Application\WikiPages` | Opening a page, its ancestors and children, backlinks, recent changes, categories, orphans, wanted pages and suggestions. |
| `Application\Revisions` | The history of a page and the comparison of two revisions. |
| `Application\WikiMaintenance` | The revisions of an erased account given to the stand-in member. |
| `Application\PageView` | A page as a reader opens it: the page, its latest revision, its level and the slug it was redirected from. |
| `Application\Levels` | The most depth of the tree and the names of its first depths. |
| `Application\Content` | The content checked and written by `phil/ujo`, its text fields and its links. |
| `Application\WikiAccess` | The store, the policy and the checks the services share. |
| `Application\Contract\WikiPolicyInterface` | Who does what in a wiki. |
| `Application\Contract\PageUrlsInterface` | The addresses of the pages, and of the creation of a missing one. |
| `Application\Linking\TitleLinker` | The titles of the other pages linked in the text of a page, proposed then applied. |
| `Application\Linking\LinkProposal` | A title found in a page, not linked yet. |
| `Application\Linking\TitleMatcher` | The titles found in inline HTML, bounded. |
| `Application\Linking\HtmlRuns` | The runs of text of inline HTML a link may be put in. |
| `Application\Linking\WikiLinkRenderer` | The `[[ ]]` links of rendered HTML turned into anchors. |
| `Domain\Identifier` | The rules of every value the package keeps. |
| `Domain\Slugs` | The slug of a title. |
| `Domain\LinkSyntax` | The `[[ ]]` links of a text, bounded. |
| `Domain\Model\Page`, `Revision`, `Link`, `Redirect`, `Category` | The entities, mapped by attributes. |
| `Domain\ValueObject\WikiLink`, `WantedPage` | A link read in a text; a title linked to that no page holds. |
| `Domain\Enum\WikiAction` | What the policy may refuse. |
| `Domain\Event\PageCreated`, `PageRevised`, `PageMoved`, `PageProtected`, `PageDeleted`, `PageRevisionErased` | The events, identifiers only. |
| `Domain\Exception\WikiExceptionInterface` | Every exception of the package: `InvalidWiki`, `ActionNotAllowed`, `PageConflict`, `MoveRefused`, `PageNotFound`, `RevisionNotFound`, `RevisionErased`. |
| `Domain\Contract\WikiRepositoryInterface` | Where the wiki is kept. |
| `Domain\Contract\PageLockInterface` | A store that locks a page while it is saved. |
| `Infrastructure\Doctrine\DoctrineWikiRepository` | The wiki in Doctrine, flushed at each write. |
| `Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Infrastructure\Memory\InMemoryWikiRepository` | The wiki in memory, for tests. |
| `Infrastructure\Policy\OpenWikiPolicy` | The policy when the application names none. |
| `Infrastructure\Routing\RouterPageUrls` | The addresses from two routes of the application. |
| `Integration\EditLock\WikiBlockStore` | The block store of `phil/edit-lock-bundle` for the pages. |
| `Integration\EditLock\BlockPlacement` | Where a saved block goes in the content of a page. |
| `Integration\PageProtection\ProtectedWikiPolicy` | The policy after the protections of `phil/page-protection`, and the subject of a title kept from creation. |
| `Integration\PageProtection\WikiViewersInterface` | The `Viewer` of `phil/content-access` a member is judged as. |
| `Integration\PageProtection\MemberViewers` | The default viewers: a member with no role, or an anonymous visitor. |

The namespaces above are under `Phil\WikiBundle\`.
