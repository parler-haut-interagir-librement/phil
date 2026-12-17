# Configuration

The bundle's configuration lives under `phil_wiki`:

```yaml
# config/packages/phil_wiki.yaml
phil_wiki:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: App\Wiki\CoursePolicy
    moderators: []
    levels:
        names: [book, chapter, page]
        max_depth: 4
    coalesce_seconds: 300
    skipped_block_types: [code, raw]
    page_urls: null
    routes:
        page: app_wiki_page
        create: app_wiki_create
    stand_in: former-member
    edit_lock:
        enabled: true
        prefix: 'wiki-page:'
        next: null
    page_protection:
        enabled: true
        decider: Phil\PageProtection\ProtectionDecider
        viewers: null
    audit:
        enabled: true
        segment: wiki
    privacy:
        enabled: true
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the pages are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `policy` | `null` | The service, a `WikiPolicyInterface`, that decides who reads, creates, edits, moves, deletes and protects. When null, everyone reads, every member creates and edits, and the moderators below do the rest. |
| `moderators` | `[]` | The members who edit protected pages, move, delete and protect pages when no policy is named. |
| `levels.names` | `[]` | The name of each depth from the top. A page deeper than the names has no level name. |
| `levels.max_depth` | `8` | The deepest a page sits, from 0 (a flat wiki) to 32. There are no more names than `max_depth + 1`. |
| `coalesce_seconds` | `300` | The window, from 0 to 3,600 seconds, in which an author's autosaves amend that author's latest revision; 0 adds a revision at every autosave. |
| `skipped_block_types` | `[code, raw]` | The block types whose text holds no link and is never linked. |
| `page_urls` | `null` | The service, a `PageUrlsInterface`, that gives the addresses of the pages to the link renderer. |
| `routes.page`, `routes.create` | `null` | The routes of a page (parameters `wiki` and `slug`) and of the creation of a missing page (parameters `wiki` and `title`), named together. They give the link renderer its addresses when `page_urls` is null. |
| `stand_in` | `former-member` | The member the revisions of an erased account are given to. |
| `edit_lock.enabled` | `false` | Registers `WikiBlockStore`, the block store of `phil/edit-lock-bundle`. |
| `edit_lock.prefix` | `wiki-page:` | The prefix of the resources of the pages, before their identifier. |
| `edit_lock.next` | `null` | The block store of the other resources of the application. |
| `page_protection.enabled` | `false` | Puts the protections of `phil/page-protection` before the policy, see [Page protection](page-protection.md). |
| `page_protection.decider` | `Phil\PageProtection\ProtectionDecider` | The `ProtectionDecider` service the protections are asked of. |
| `audit.enabled` | `false` | Writes each erased revision to the trail of `phil/audit-bundle` (`AuditRevisionErasures`), without what was erased. |
| `audit.segment` | `wiki` | The segment of the trail the erasures are written to. |
| `privacy.enabled` | `false` | Registers `WikiPrivacy`, the wiki's part of the erasure requests of `phil/privacy-bundle`. |
| `page_protection.viewers` | `null` | The service, a `WikiViewersInterface`, that turns a member into the `Viewer` the protections judge; when null, `MemberViewers` gives a member their identifier alone. |

Without `page_urls` or `routes`, the bundle registers no `WikiLinkRenderer`.
