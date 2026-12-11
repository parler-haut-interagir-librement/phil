# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Supply a member's linked-role values | Implement `MemberMetadata`, from the trust levels, memberships or badges of the application |
| Keep which service event mirrors which site event | Implement `MirroredEvents`, in the application's database; `InMemoryMirroredEvents` is for tests |
| Add a chat service | Implement `LinkedRolesGateway`, `ServerRolesGateway`, `ScheduledEventsGateway` and `ServerMembersGateway`, as `DiscordAdapter` does |
| Send announcements through another notifier transport | Implement `AnnouncementOptions`, which turns an announcement's mentions and silence into that transport's options |

A gateway may implement only the ports its service supports: a service without linked roles leaves
`RoleConnectionUpdater` unused.
