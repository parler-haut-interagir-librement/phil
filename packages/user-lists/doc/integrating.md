# Integrating a feature

## Composing a feed

The feed of a list shows the posts of its members. The feature that composes feeds — on the follows of
`phil/follow-bundle`, for instance — asks for the members, then applies the owner's choices:

```php
$list = $lists->get($viewer, $listId);          // ListNotFound for someone else's private list
$authors = $lists->members($viewer, $listId);

$feed = $posts->byAuthors($authors, replies: $list->definition->repliesPolicy);
```

- `RepliesPolicy::Followed` keeps the replies of the members to anyone the owner follows; `List`, their replies to one
  another; `None`, no reply.
- The **home feed** leaves out the members of the owner's exclusive lists:
  `$posts->home($owner, except: $lists->exclusiveMembersOf($owner))`. That call reads the owner's lists once and the
  members of the exclusive ones in one read of the store.
- What the viewer muted, ignored or blocked with `phil/user-blocks` still applies to the posts of the feed: a list
  gathers authors, it does not lift a measure.

## Naming recipients

An owner names the recipients of an invitation or a group conversation by one of their lists:

```php
$recipients = $lists->recipientsOf($owner, $listId);   // the members, never the owner
```

Only the owner uses their list this way, shared or not. The feature sending the invitation still checks each recipient
as it would one named by hand: a member who blocked the owner is refused by `phil/user-blocks`, for instance.

## Ticking boxes

The menu "Add to lists" beside a member shows each of the owner's lists, ticked if the member is on it:

```php
$all = $lists->listsOf($owner);
$ticked = $lists->listsContaining($owner, $member);
$counts = $lists->memberCounts($owner);               // by list identifier, in one read
```

`add()` and `remove()` say whether they changed something; `addMany()` says how many members were new.

## The membership policy

`Contract\MembershipPolicyInterface` decides whether an owner may put a member on their lists. It is asked once for
each member not on the list yet, before anything is written. Without one, `AnyMemberPolicy` lets anyone be listed.

```php
use Phil\UserLists\Contract\MembershipPolicyInterface;

final readonly class FollowedAndNotBlocking implements MembershipPolicyInterface
{
    public function __construct(private Follows $follows, private UserBlocks $blocks)
    {
    }

    public function mayAdd(string $owner, string $member): bool
    {
        return $this->follows->isFollowing($owner, $member)
            && $this->blocks->canInteract($owner, $member, Interaction::Follow);
    }
}
```

A refusal throws `Exception\MemberRefused`, whose message names the member and no reason: show it in words that do not
say whether a block, a setting or a missing follow lies behind it.

## Exporting and forgetting

- `exportOf($owner)` gives the owner's lists with their members, for the export of their data.
- `forgetMember($member)` deletes the lists the member owns, with their members, and takes the member off everyone's
  lists. It dispatches nothing: the erasure of an account is not a list changed.
