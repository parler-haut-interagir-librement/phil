# Notifications

With phil/notifications-bundle registered, the bundle tells the authors of the ideas linked to an item where it
stands. `NotifyIdeaAuthors` listens to the events of the roadmap and sends one notification per change, to each author
once, however many of their ideas the item holds:

| Type | Sent when | Data | Channels |
|---|---|---|---|
| `phil_roadmap.idea_linked` | An editor links the author's idea to an item. | `idea` | site, email |
| `phil_roadmap.item_moved` | The item moves to another column. | `from`, `to`: `now`, `next` or `later` | site, low importance |
| `phil_roadmap.item_shipped` | The item ships. | none | site, email |
| `phil_roadmap.item_dropped` | The item is dropped. | none | site, email |

The bundle declares the four types to phil/notifications-bundle, and ships their English and French titles and bodies
in its `phil_notifications` domain; the application overrides them, or the channels of each type, in its own
configuration. Each member keeps the choices phil/notifications-bundle gives them.

The notification is about the item: its subject is `phil_roadmap.item`, which `RoadmapItemSubjects` names by the
item's title, with the absolute address of its page when `notifications.item_route` names the route of that page,
which takes the item's `id`.

Nobody is told:

- of an item without ideas;
- for an idea the store no longer holds;
- when the author is the stand-in of erased accounts of phil/ideas-bundle, `deleted-member`;
- when the author's identifier is one a notification cannot carry: longer than 190 characters, or with anything else
  than an ASCII letter, a digit, `_`, `.`, `:` or `-`. The other authors are told, and the roadmap changes all the same.

The editor who made the change is not named: the events of the roadmap carry identifiers of items and ideas only.

## Turning them off

```yaml
phil_roadmap:
    notifications:
        enabled: false
```

The events stay: an application that tells the authors its own way listens to `IdeaLinked`, `ItemMoved`,
`ItemShipped` and `ItemDropped`. The supporters of the ideas are not told by the bundle, since phil/ideas-bundle does
not list who supports an idea; `ItemShipped` names the ideas for the application to do so.
