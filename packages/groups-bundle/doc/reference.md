# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\GroupsBundle\PhilGroupsBundle` | The bundle: its configuration `phil_groups`, its services and its Doctrine mapping. |
| `Phil\GroupsBundle\Application\Groups` | Creating, revising, deleting groups; every change of a membership; roles and permissions; forgetting a person. |
| `Phil\GroupsBundle\Application\Meetings` | Scheduling, rescheduling and cancelling meetings; occurrences; attendance. |
| `Phil\GroupsBundle\Application\GroupPages` | The page of a group, its members, its requests and the directory. |
| `Phil\GroupsBundle\Application\GroupPage` | The page of a group as one person sees it. |
| `Phil\GroupsBundle\Application\GroupModules` | The kind `group`, the module `meetings` and its permissions. |
| `Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface` | Who may create a group. |
| `Phil\GroupsBundle\Application\CreationRefusal` | Why a member may not create a group, in English for the logs and in the language of the page. |
| `Phil\GroupsBundle\Domain\Model\Group` | A group, kept in `phil_groups_group`. |
| `Phil\GroupsBundle\Domain\Model\Membership` | A request, an invitation or an active membership with its role, kept in `phil_groups_membership`. |
| `Phil\GroupsBundle\Domain\Model\Meeting` | A meeting, once or recurring, kept in `phil_groups_meeting`. |
| `Phil\GroupsBundle\Domain\Model\Attendance` | Whether a member came to an occurrence, kept in `phil_groups_attendance`. |
| `Phil\GroupsBundle\Domain\ValueObject\Occurrence` | One occurrence of a meeting, its start, end and key. |
| `Phil\GroupsBundle\Domain\Enum\Visibility` | Public, unlisted, private or secret. |
| `Phil\GroupsBundle\Domain\Enum\JoinPolicy` | Open, on request or on invitation. |
| `Phil\GroupsBundle\Domain\Enum\GroupRole` | Organizer, co-organizer or member. |
| `Phil\GroupsBundle\Domain\Enum\MembershipStatus` | Requested, invited or active. |
| `Phil\GroupsBundle\Domain\Enum\MembershipChange` | What happened to a membership, in `MembershipChanged`. |
| `Phil\GroupsBundle\Domain\GroupAccess` | Whether a person sees the card and the content of a group. |
| `Phil\GroupsBundle\Domain\Identifier` | The rules and bounds of the values the package keeps. |
| `Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface` | Where groups and memberships are kept. |
| `Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface` | Where meetings and attendance are kept. |
| `Phil\GroupsBundle\Domain\Event\GroupCreated`, `GroupDeleted`, `GroupOrphaned` | A group was created, deleted, or left without an organizer. |
| `Phil\GroupsBundle\Domain\Event\MembershipChanged` | A membership changed. |
| `Phil\GroupsBundle\Domain\Event\MeetingScheduled`, `MeetingCancelled`, `AttendanceRecorded` | A meeting was scheduled or changed, cancelled, or its attendance recorded. |
| `Phil\GroupsBundle\Domain\Exception\GroupsExceptionInterface` | Every exception of the package. |
| `Phil\GroupsBundle\Domain\Exception\InvalidGroup` | A value breaks its rule or bound. |
| `Phil\GroupsBundle\Domain\Exception\GroupNotFound`, `MeetingNotFound` | Not found, or hidden from the person asking. |
| `Phil\GroupsBundle\Domain\Exception\ActionNotAllowed` | The person lacks the role, permission or level. |
| `Phil\GroupsBundle\Domain\Exception\MembershipRefused` | The membership cannot change that way. |
| `Phil\GroupsBundle\Domain\Exception\LastOrganizer` | The change would leave the group without an organizer. |
| `Phil\GroupsBundle\Domain\Exception\SlugTaken` | Another group goes by the slug. |
| `Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository`, `DoctrineMeetingRepository` | The Doctrine stores. |
| `Phil\GroupsBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Phil\GroupsBundle\Infrastructure\Memory\InMemoryGroupRepository`, `InMemoryMeetingRepository` | The memory stores, for tests and scripts. |
| `Phil\GroupsBundle\Infrastructure\Policy\TrustLevelCreationPolicy` | Creation opened by a privilege of the trust ladder. |
| `Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy` | Creation open to every member. |
| `Phil\GroupsBundle\Infrastructure\Privacy\GroupsPrivacy` | With `phil/privacy-bundle`: the export and the erasure of a person, module `groups`. |
| `Phil\GroupsBundle\Infrastructure\Http\GroupsController` | The pages: the directory, the page of a group, its forms. |
| `Phil\GroupsBundle\Infrastructure\Http\GroupForm` | What was typed in the form of a group, and the rule each refused field breaks. |
| `Phil\GroupsBundle\Infrastructure\Http\FormError` | Why a field was refused: a message and its parameters. |
