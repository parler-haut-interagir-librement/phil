# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Choose who goes on a list | Set `membership.policy` to a service implementing `Phil\UserLists\Contract\MembershipPolicyInterface`; it replaces the rules |
| Let the owner list only whom they follow | Set `membership.followed_members` to a `Phil\UserListsBundle\Application\Contract\FollowedMembersInterface`, and add the rule `followed` |
| Name the members on the pages | Set `pages.directory` to a `MemberDirectoryInterface`: see [the pages](pages.md) |
| Give the lists a feed | Set `pages.feed` to a `ListFeedInterface`: see [the pages](pages.md) |
| Name the signed-in member | Set `pages.current_member` to a `CurrentMemberInterface` |
| Change a page | Override its template in `templates/bundles/PhilUserListsBundle/` |
| Keep the lists elsewhere | Alias `Phil\UserLists\Contract\UserListsStoreInterface` to your own store, and set `privacy: false`: the bundle answers phil/privacy-bundle for the Doctrine tables only, answer it for yours |
| React to a change | Listen to the events of phil/user-lists (`ListCreated`, `MemberAdded`, …) on Symfony's event dispatcher; they carry identifiers only |

## Only the members the owner follows

With phil/follow-bundle, where `member` is its `member_subject_type`:

```php
use Phil\FollowBundle\Application\Follows;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\UserListsBundle\Application\Contract\FollowedMembersInterface;

final readonly class FollowedMembers implements FollowedMembersInterface
{
    public function __construct(private Follows $follows)
    {
    }

    public function follows(string $follower, string $member): bool
    {
        return $this->follows->state($follower, new SubjectReference('member', $member))->follows();
    }
}
```

```yaml
phil_user_lists:
    membership:
        rules: [default, followed]
        followed_members: App\Lists\FollowedMembers
```

phil/notifications-bundle takes identifiers of letters, digits, `_`, `.`, `:` and `-`: another one is refused with an
exception.

The rule is read when a member is put on a list: one the owner stops following later stays on it.
