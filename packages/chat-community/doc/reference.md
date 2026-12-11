# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Domain\Announcement\Announcement` | A message posted one way to the service; silent or not |
| `Domain\Announcement\AllowedMentions` | Who an announcement may notify: no one by default, the roles and members named, or everyone when chosen |
| `Domain\LinkedRoles\MetadataType` | How the server compares a member's value with a linked role's threshold |
| `Domain\LinkedRoles\RoleMetadata` | One criterion offered to linked roles: key, name, description, type, translations |
| `Domain\LinkedRoles\RoleConnectionSchema` | The criteria of one site, five at most; `defaults()`; `connection()` checks a member's values |
| `Domain\LinkedRoles\RoleConnection` | What the site says of one member to linked roles |
| `Domain\Roles\RoleMapping` | Site roles and the server roles each gives; the managed roles; the changes a member needs |
| `Domain\Roles\RoleChanges` | Server roles to give and to take; `reversed()` undoes them |
| `Domain\Events\CommunityEvent` | One occurrence of a site event, at a place outside the service |
| `Domain\Moderation\Sanction` | A restriction the service reports, active until its end |
| `Domain\Moderation\SanctionKind` | `Timeout` |
| `Domain\Server\JoinConsent` | A member's recorded agreement to join the server |
| `Domain\Server\ServerWidget` | The server's name, members present and invitation |
| `Application\RoleConnectionUpdater` | Registers the criteria and pushes a member's values |
| `Application\RoleSynchronizer` | Gives and takes managed server roles, logging each change |
| `Application\EventMirror` | Creates, updates and cancels mirrored events; reads the interested count |
| `Application\AnnouncementPublisher` | Posts announcements through symfony/notifier |
| `Application\ServerJoiner` | Adds a consenting member with their mapped roles |
| `Application\ModerationBoard` | The sanctions in force; logs the end of the expired ones |
| `Application\Port\MemberMetadata` | The application's source of linked-role values |
| `Application\Port\MirroredEvents` | The application's record of mirrored events |
| `Application\Port\LinkedRolesGateway` | A service's linked roles |
| `Application\Port\ServerRolesGateway` | A service's server roles |
| `Application\Port\ScheduledEventsGateway` | A service's scheduled events |
| `Application\Port\ServerMembersGateway` | Joining, sanctions and the widget of a service |
| `Application\Port\AnnouncementOptions` | The options of one notifier transport for an announcement |
| `Application\Exception\UnexpectedResponse` | A body from the service that cannot be read |
| `Infrastructure\Discord\DiscordAdapter` | Every gateway, for one Discord server, over the HTTP API |
| `Infrastructure\Discord\DiscordAnnouncementOptions` | `allowed_mentions` and the silent flag of the Discord webhook transport |
| `Infrastructure\Discord\DiscordPayloads` | The strict readers of Discord's answers |
| `Infrastructure\Discord\Snowflake` | Checks a Discord id before it goes into a path |
| `Infrastructure\InMemory\InMemoryMirroredEvents` | `MirroredEvents` in memory, for tests |

Every type is under the `Phil\ChatCommunity` namespace.
