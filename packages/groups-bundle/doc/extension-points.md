# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Decide who creates a group | Implement `Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface` — return null to allow, a reason to refuse: a string shown as it is, or a `TranslatableInterface`, such as `CreationRefusal`, said in the language of the page — and name the service in `creation.policy`. |
| Open the creation to every member | Set `creation.privilege: ~`. |
| Keep groups elsewhere than Doctrine | Alias `Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface` and `MeetingRepositoryInterface` to your own services. |
| Add modules to groups | Declare `Phil\Spaces\ModuleDefinition`s with the kind `group` in the application's registry; their permissions name the roles `organizer`, `co_organizer` and `member`. |
| Give the meetings a tab | Pass a `Phil\Spaces\Tab` to `GroupModules::meetings()`. |
| React to a change | Listen to `GroupCreated`, `GroupDeleted`, `GroupOrphaned`, `MembershipChanged`, `MeetingScheduled`, `MeetingCancelled` or `AttendanceRecorded`; each carries identifiers only, so a listener reads the rest from the services. |
| Render the page | Render `@PhilGroups/group.html.twig` and `directory.html.twig` from your controllers, or read `GroupPages::page()`, `members()`, `requests()` and `directory()` in your own templates; see [Templates](templates.md). |

The names of the kind `group`, of the module `meetings`, of its permissions and of the roles are part of the
behaviour the CHANGELOG reports.
