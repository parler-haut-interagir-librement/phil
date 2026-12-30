# Configuration

The bundle's configuration lives under `phil_forum`. Every option has a default; the example sets them all:

```yaml
# config/packages/phil_forum.yaml
phil_forum:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: ~
    moderators: ['member-1']
    forum_moderators:
        course: ['tutor-7']
    ranker: ~
    newcomers:
        service: ~
        trust_levels: Phil\TrustLevels\TrustLevels
        privilege: post_links
        threads_per_day: 3
        replies_per_day: 20
        links: false
    user_blocks: Phil\UserBlocks\UserBlocks
    moderation: true
    stand_in: deleted-member
    correction_seconds: 300
    privacy: true
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `store` | `doctrine` | Where the forums are kept: `doctrine`, or `memory` for tests. |
| `entity_manager` | `default` | The Doctrine entity manager of the tables. |
| `policy` | `null` | The service, a `ForumPolicyInterface`, that decides who reads, starts threads, replies, votes and moderates. When null, every member does all but moderate, and the moderators below moderate. |
| `moderators` | `[]` | The members who moderate every forum, when no policy is named. |
| `forum_moderators` | `{}` | The members who moderate a forum and the forums under it, by forum key, when no policy is named. |
| `ranker` | `null` | The service, a `Phil\Ranking\Ranker`, that computes the Hot key and sorts the replies by votes; one with the default policy of phil/ranking when null. |
| `newcomers.service` | `null` | The service, a `NewcomersInterface`, that names the new accounts. |
| `newcomers.trust_levels` | `null` | The service, a `Phil\TrustLevels\TrustLevels`, whose levels name the new accounts: those without the privilege below. Name this or `newcomers.service`, not both; with neither, no account is new. |
| `newcomers.privilege` | `post_links` | The privilege of phil/trust-levels that ends the limits. |
| `newcomers.threads_per_day` | `3` | The threads a new account starts in 24 hours, 0 to 1,000. |
| `newcomers.replies_per_day` | `20` | The replies a new account posts in 24 hours, 0 to 1,000. |
| `newcomers.links` | `false` | Whether a new account posts links: a thread's link, or an address in a text. |
| `user_blocks` | `null` | The service, a `Phil\UserBlocks\UserBlocks`, whose blocks refuse replies between two members. |
| `moderation` | `false` | Registers the threads and replies as targets of phil/moderation-bundle: `forum.thread` and `forum.post`. |
| `stand_in` | `deleted-member` | The member the threads and replies of an erased account are given to. |
| `correction_seconds` | `300` | The seconds after a post during which its author corrects it without leaving a former text nor the mention of an edit, 0 to 86,400; `0` keeps every revision. See [Former texts](forums.md#former-texts). |
| `privacy` | `false` | Registers `ForumPrivacy`, the forums' part of the erasure and access requests of `phil/privacy-bundle`. |

The moderators of a forum skip the limits of new accounts, the slow mode and the closing of a thread.

## The policy

The default policy suits a community where every member takes part everywhere. A course, a club or a paid space
writes its own: one class that answers, for a member and the path of a forum — its key and those above it, top
first —, whether an action is refused and why, and whether the member moderates.

```php
use Phil\ForumBundle\Application\Contract\ForumPolicyInterface;
use Phil\ForumBundle\Domain\Enum\ForumAction;

final readonly class CoursePolicy implements ForumPolicyInterface
{
    public function __construct(private Enrolments $enrolments) {}

    public function refusal(ForumAction $action, string $member, array $path): ?string
    {
        if ('course' === $path[0] && !$this->enrolments->isEnrolled($member)) {
            return ForumAction::Read === $action ? 'Enrol to read the course forums.' : 'Enrol to take part.';
        }

        return null;
    }

    public function moderates(string $member, array $path): bool
    {
        return 'course' === $path[0] && $this->enrolments->isTutor($member);
    }
}
```

```yaml
phil_forum:
    policy: App\Forum\CoursePolicy
```

The policy holds no state between calls: the bundle asks it on every action.
