# Groups

`Phil\GroupsBundle\Application\Groups` creates, revises and deletes groups and changes their memberships.
`Phil\GroupsBundle\Application\GroupPages` reads what a page shows. Members are stable identifiers of the
application — never email addresses — of 1 to 191 bytes of printable UTF-8.

## A group

| Field | Rule |
|---|---|
| Identifier | A ULID the bundle gives. It also names the group's space: `Groups::space($id)`, of kind `group`. |
| Slug | 1 to 64 lowercase letters, digits or inner `-`, unique. |
| Name | 1 to 120 characters on one line. |
| Description | Up to 10,000 bytes; line breaks and tabs kept, `\r\n` read as `\n`. |
| Visibility | `Visibility::Public`, `Unlisted`, `Private` or `Secret`. |
| Way of joining | `JoinPolicy::Open`, `Request` or `Invitation`. |

```php
$group = $groups->create($creator, 'chess-club', 'Chess club', 'Tuesday evenings.', Visibility::Private, JoinPolicy::Request);
$groups->revise($group->id(), $organizer, 'chess-club', 'Chess and go', '', Visibility::Public, JoinPolicy::Open);
$groups->delete($group->id(), $organizer);
```

`create()` asks the creation policy first; a refusal throws `ActionNotAllowed` with the policy's reason. The creator
becomes the first organizer, and the group's space enables the `default_modules`. A slug already used throws
`SlugTaken`. `delete()` removes the memberships, the meetings and their attendance, and forgets the space.

Both are done whole or not at all. A store of the spaces on another connection does not follow: a failure may leave
there the modules of a group that does not exist, which nothing shows.

## Visibility

| Visibility | Directory | Card for an outsider | Content for an outsider |
|---|---|---|---|
| Public | Listed | Shown | Shown |
| Unlisted | Not listed | Shown | Shown |
| Private | Listed | Shown | Members only |
| Secret | Not listed | Not found | Members only |

The card is the name, the description and the way to join. A person who asked or was invited sees the card of a secret
group, never its content. Everywhere a secret group is hidden, it is reported as not found (`GroupNotFound`) rather
than forbidden, so that its existence does not leak.

## Joining

| Way of joining | `join()` gives |
|---|---|
| Open | An active membership. |
| Request | A request; asking again gives the same request. An organizer or co-organizer calls `approve()`. |
| Invitation | `MembershipRefused`, unless the person was invited by `invite()`: then an active membership. |

`invite()` on a person who asked approves the request. `leave()` lets a person leave, withdraw a request or decline an
invitation. `remove()` lets an organizer or co-organizer remove a member, decline a request or withdraw an invitation.

## Roles

| Role | Can |
|---|---|
| `organizer` | Everything below, and revise or delete the group, give roles, remove a co-organizer or another organizer. |
| `co_organizer` | Invite, approve, remove members; schedule meetings by default. |
| `member` | Take part, as the modules of the space allow. |

`changeRole()` is for organizers, on active members. A group keeps at least one organizer: the last one neither
leaves, is removed nor steps down (`LastOrganizer`); make another member an organizer first, which is how the group
changes hands.

Two changes of one group run one after the other, so this holds when two organizers leave at once. Call the service
outside a transaction of your own: on MySQL and MariaDB, one that has already read keeps its older view.

`roleOf()` gives the role of an active member and null for anyone else. `allows($groupId, $member, $permission)` asks
the group's space whether the member's role holds a permission of an active module; a person who is not an active
member holds none.

## Forgetting a person

`forgetMember($member)` removes every membership of the person and every attendance row, and returns the identifiers of
the groups left without an organizer. Each of those also dispatches `GroupOrphaned`, for the administration to name a
new organizer. The groups and the meetings the person created, the invitations they sent and the attendance they
recorded stay, and name `deleted-member` instead.

`export($member)` gives the memberships of a person — group, role, status, date of the last change and date they
joined — and the attendance recorded for them, without who invited them or who recorded it. With phil/privacy-bundle
installed, `GroupsPrivacy` does both in a person's access and erasure requests, as the module `groups`, with nothing to
configure.

## The page and the directory

```php
$page = $pages->page('chess-club', $viewer); // $viewer is null for a visitor signed out
$page->contentVisible; // whether to show the tabs and the content
$page->tabs;           // the tabs of the active modules, empty when the content is hidden
$page->memberCount;
$page->role();         // the viewer's role, when an active member
$page->canJoin();      // whether to offer "Join" or "Ask to join"
$page->managesMembers();

$pages->directory(50, 0);                 // public and private groups, by name
$pages->members($groupId, $viewer, 50, 0); // organizers first, for whoever sees the content
$pages->requests($groupId, $viewer);       // the requests, for organizers and co-organizers; empty for anyone else
```

Every listing returns 1 to 200 rows.

## Events

Each change is dispatched as a PSR-14 event that carries identifiers only: `GroupCreated`, `GroupDeleted`,
`GroupOrphaned`, and `MembershipChanged` with a `MembershipChange` — `joined`, `requested`, `invited`, `approved`,
`role_changed`, `left`, `removed` or `forgotten` — and the member who acted when it was not the person.
