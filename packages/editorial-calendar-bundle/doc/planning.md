# Planning

## Who sees, plans and publishes

Three attributes are asked of the voters of the application. Without a voter that knows them, nobody sees the calendar.

| Attribute | Subject | What it allows |
|---|---|---|
| `PHIL_EDITORIAL_VIEW` | none | Seeing every page. Without it, they answer 404. |
| `PHIL_EDITORIAL_PLAN` | a `PlannedItem`, or none to open the form of a new one | Planning, changing, moving, deleting. |
| `PHIL_EDITORIAL_PUBLISH` | a `PlannedItem` | Scheduling, publishing, withdrawing what is published. |

What is scheduled goes out alone, so scheduling is publishing: an item scheduled or published, and a batch that holds
one, are changed only by who has the third right. An item that is not ready holds back a batch: withdrawing it, deleting
it or taking it out of a batch that holds one scheduled needs that right too. Its text is still changed, and its state
taken up to ready, with the second right alone.

```php
namespace App\Security;

use Phil\EditorialCalendarBundle\Infrastructure\Security\VotersAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, mixed>
 */
final class EditorialVoter extends Voter
{
    public function __construct(private AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [VotersAccess::VIEW, VotersAccess::PLAN, VotersAccess::PUBLISH], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->decisions->decide($token, [VotersAccess::PUBLISH === $attribute ? 'ROLE_CHIEF_EDITOR' : 'ROLE_EDITOR']);
    }
}
```

A voter may judge by the section, the author or the content of the item. A new item is judged as it would be saved. A
change is judged on the item as it was and as it would be saved, and another section or author does not make an item
publishable by someone who could not publish it: who publishes only `sports` does not move an item of `news` there to
publish it.

The section and the author are what a person typed: they do not say whose content it is. When some contents are not for
everyone to publish, judge `$item->content` too, in both rights. `IdeaContent::is($item->content)` says that an item has
none yet.

The pages check these rights; the services do not. Check them yourself, by `EditorialRights`, before you call
`EditorialPlanner` or `Publications` for a person. `plan()` and `edit()` take, as their last argument, a closure that
receives the item to save and throws to refuse it:

```php
$planner->edit($id, $revision, $input, function (PlannedItem $was, PlannedItem $edited) use ($rights): void {
    if (!$rights->mayReplace($was, $edited)) {
        throw new AccessDeniedException();
    }
});
```

For an item in a batch, or that joins one, these rights depend on the
other items of the batch: give the revision of that batch, read before them, as the last argument of `moveTo()`,
`remove()`, `joinBatch()` or `leaveBatch()`. A batch changed since is then refused as stale.

## An item

An item starts as an idea. Its content is a reference, `article:42`, left blank while it does not exist: the item then
cannot become ready. Its author is a stable identifier, never an email address.

```php
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendarBundle\Application\ItemInput;

$item = $planner->plan(new ItemInput('Spring programme', 'fr-CA', 'user-12'));
$item = $planner->edit($item->id, 1, new ItemInput('Spring programme', 'fr-CA', 'user-12', 'page:7', new DateTimeImmutable('2027-03-01 09:00')));
$item = $planner->moveTo($item->id, 2, ItemState::Drafting);
$item = $planner->moveTo($item->id, 3, ItemState::Ready);
```

Each change names the revision it was made on, which grows with each change: read it on the item before the next one.
When someone else changed the item since, it is refused as stale and nothing is saved.

| From | To |
|---|---|
| Idea | Being written, withdrawn |
| Being written | Idea, ready, withdrawn |
| Ready | Being written, scheduled, published, withdrawn |
| Scheduled | Ready, published, withdrawn |
| Published | Withdrawn |
| Withdrawn | Idea |

A link of your application opens the form of a new item already filled:

```twig
<a href="{{ path('phil_editorial_item_new', {content: 'article:42', title: article.title, date: '2027-03-01'}) }}">Plan</a>
```

## A batch

A batch starts from the page of its first item, takes at most 100 items still to publish, and gives them its moment, or
none to be published by hand. An item is in one batch at most.

An item taken out of its batch keeps the moment of the batch. If it was scheduled, it is only ready again, so that it
does not go out alone. A batch left empty is deleted.

## The calendar

A month, a week or a day, in the time zone of the calendar, days of 23 and 25 hours included. The filter keeps one
author, one section or one state, and leaves out the transitions planned elsewhere. An item late is one whose moment is
past and that is not out.

Below the days, the page lists what to check in the period: a content planned twice in one language, an item planned and
not ready, and, when the [configuration](configuration.md) asks for it, publications too close and long gaps.

An item moved to another day keeps its local time. A time the clocks skip in spring is refused.
