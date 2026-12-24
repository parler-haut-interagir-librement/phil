# Configuration

The bundle's configuration lives under `phil_roadmap`:

```yaml
# config/packages/phil_roadmap.yaml
phil_roadmap:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: null
    editors: ['member-1']
    board_editors:
        product: ['member-7']
    sync_idea_statuses: false
    listen_to_ideas: true
    stand_in: deleted-member
    notifications:
        enabled: true
        item_route: app_roadmap_item
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the items are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `policy` | `null` | The service, a `RoadmapPolicyInterface`, that decides who edits a roadmap; when null, the editors below. |
| `editors` | `[]` | The members who edit every roadmap when no policy is named. |
| `board_editors` | `{}` | The members who edit a roadmap, by board key, when no policy is named. |
| `sync_idea_statuses` | `false` | Gives the linked ideas the status of their item: in progress for "now", planned for "next" and "later", done once shipped. The editor must moderate the ideas of the board. |
| `listen_to_ideas` | `true` | Counts an item again when the supports of its ideas change, and follows their merges and deletions. |
| `stand_in` | `deleted-member` | The member the items and links of an erased account are given to. |
| `notifications.enabled` | `true` | Tells the authors of the linked ideas where the item stands, through phil/notifications-bundle, when that bundle is registered; see [Notifications](notifications.md). |
| `notifications.item_route` | `null` | The route of an item's page, given its `id`, for the link of the notifications; no link when null. |

Everyone reads a roadmap; the policy decides only who edits it.
