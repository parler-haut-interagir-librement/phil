# Configuration

The bundle's configuration lives under `phil_curated_lists`:

```yaml
# config/packages/phil_curated_lists.yaml
phil_curated_lists:
    store: doctrine
    connection: default
    table: phil_curated_list
    contribution:
        policy: trust_privilege
        privilege: contribute_to_lists
    item_presenter: App\Lists\ItemPresenter
    pages:
        enabled: true
        layout: 'base.html.twig'
        current_member: null
        directory: App\Lists\Members
        member_finder: App\Lists\MemberFinder
        indexed: false
        per_page: 50
    privacy: true
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the lists are kept: `doctrine`, or `memory` for tests. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `table` | `phil_curated_list` | The table of the lists; the others take its name followed by `_collaborator`, `_entry` and `_owner`. Up to 40 lowercase letters, digits or `_`, not starting with a digit. |
| `contribution.policy` | `curators_only` | Who adds to an open list besides its curators: `curators_only` (nobody), `any_member`, or `trust_privilege` (the members whose trust level opens `contribution.privilege`, through phil/trust-levels-bundle). |
| `contribution.privilege` | `null` | The privilege of the trust ladder that opens the open lists; required by `trust_privilege`. |
| `contribution.service` | `null` | A service of the application, a `ContributionPolicyInterface`, that replaces the policy. |
| `item_presenter` | `null` | The service that shows an item in an export and on the pages, an `ItemPresenterInterface`; with it, `MarkdownExport` and `OpmlExport` are public services. |
| `pages.enabled` | `false` | Registers [the pages](pages.md), which need `item_presenter`; their routes are imported apart. |
| `pages.layout` | `@PhilCuratedLists/layout.html.twig` | The template the pages extend, filling its blocks `title` and `main`. |
| `pages.current_member` | `null` | The service, a `CurrentMemberInterface`, that names the signed-in member; when null, the user identifier of the security token. |
| `pages.directory` | `null` | The service, a `MemberDirectoryInterface`, that gives the names and the profiles; when null, the pages show identifiers. |
| `pages.member_finder` | `null` | The service, a `MemberFinderInterface`, that finds the collaborator an owner names; when null, the owner types an identifier. |
| `pages.indexed` | `false` | Whether search engines may index the pages of the public lists. |
| `pages.per_page` | `50` | How many entries of a list, or lists of an item, a page shows: 1 to 200. |
| `privacy` | `true` | Answers the export and the erasure of phil/privacy-bundle, when installed, for the Doctrine store. |

A wrong value stops the build of the container with what to change; so do `trust_privilege` without
phil/trust-levels-bundle, and the pages without `item_presenter` or a component they need.
