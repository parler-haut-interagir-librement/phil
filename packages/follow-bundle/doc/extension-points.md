# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## Ports written by the application

Each port is an interface of `Phil\FollowBundle\Application\Contract`, named in the configuration.

### `FollowAccess` (`access`)

| Method | Contract |
|---|---|
| `filter(SubjectReference $subject, list<string> $members): list<string>` | The members allowed to follow the subject and hear of its activity, in the order given; asked once per page of followers, so one query for the page |

`OpenAccess` allows everyone. Required with Symfony Security.

### `FollowApproval` (`approval`)

| Method | Contract |
|---|---|
| `approverOf(SubjectReference $subject, string $follower): ?string` | The member who approves a new follower, or null for an open subject |

`OpenFollowing`, the default, leaves every subject open.

### `SubjectParents` (`parents`)

| Method | Contract |
|---|---|
| `parentsOf(SubjectReference $subject): iterable<SubjectReference>` | The parents, nearest first; read up to `inheritance.max_depth` |

`NoParents`, the default, gives none.

### `MemberInteractions` (`user_blocks`)

| Method | Contract |
|---|---|
| `mayFollow(string $member, string $other): bool` | Whether the member may follow the other, or ask them for a mutual relationship |
| `toNotify(string $actor, list<string> $recipients): list<string>` | The recipients, 1,000 at most, to notify of what the actor did, in the order given |

`UserBlocksInteractions` reads phil/user-blocks when `user_blocks` names its service; `AllInteractions`, the default,
lets everything through. An application that keeps its blocks elsewhere aliases the interface to its own service, and
calls `Follows::unfollow()` and `Mutuals::end()` when a member blocks another.

### `CurrentRecipient` (`current_member`)

The `CurrentRecipient` of phil/notifications-bundle names the current member of the forms and templates; that bundle's
own when `current_member` is null.

## Services the application calls

| Service | What it does |
|---|---|
| `Follows` | `follow()`, `unfollow()`, `state()`, `following()`, `seen()` |
| `FollowRequests` | `pendingFor()`, `sentBy()`, `accept()`, `reject()`, `withdraw()` |
| `Mutuals` | `request()`, `end()`, `areMutual()`, `pending()`, `of()`, `enabled()` |
| `Followers` | `followersOf()`, `count()`, `isHidden()`, `followersHidden()`, `hideFollowers()` |
| `AutoFollow` | `created()`, `replied()` |
| `Activities` | `publish()` |

## Translations

The labels of the pages are in the translation domain `phil_follow`, the notification types in `phil_notifications`. The
labels that follow a count — `followers.title`, `follow.activity.body` and `follow.activity_quiet.body` — are in the
catalogues `phil_follow+intl-icu` and `phil_notifications+intl-icu`, in ICU MessageFormat: an application overrides them
in its own `translations/<domain>+intl-icu.<locale>.*`, where `{count}` chooses the plural form and `#` prints it.

## Messages

| Message | Handler | Carries |
|---|---|---|
| `FanOutActivity` | `FanOutActivityHandler` | The identifier of the activity and the last member of the page before |
| `PurgeFollowRecords` | `PurgeFollowRecordsHandler` | Nothing |

## Integrations

| With | The bundle |
|---|---|
| phil/notifications-bundle | Sends through `Notifications`, declares its types, translates them |
| Doctrine ORM | Adds its tables to the generated schema |
| Symfony Messenger | Sends the pages by `FanOutActivity` messages |
| Symfony Scheduler | Purges every day, with a lock and a state when they exist |
| phil/user-blocks | Follows its blocks, ignores and mutes, and ends the follows of two members one of whom blocks the other |
| phil/privacy-bundle | Exports and erases a member's records |
| Twig | Registers its functions, templates and forms |
