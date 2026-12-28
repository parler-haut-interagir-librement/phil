# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Give the grants of a person | Implement `Phil\ContentAccess\Entitlement\Entitlements`; autoconfiguration tags it `phil_content_access.entitlements` |
| Let a rule read the application's facts about a content | Implement `Application\Contract\ContentFacts`; autoconfiguration tags it `phil_content_access.facts` |
| Add a condition a rule may name | Implement `Phil\Rules\Type\ConditionType` and tag it `phil_content_access.condition_type` |
| Say who a user is | Implement `Infrastructure\Security\AccessSubject` on the user class |
| Decide for another viewer | Pass a `Viewer` to `ContentAccess::decide()` |
| Replace the viewer of the request | Alias `Application\Contract\ViewerProvider` to your own service |
| Forget a person's grants within a request | Call `RequestEntitlements::forget()` after changing them |

Every implementation keeps nothing from one request to the next, so that one instance serves every request of a worker.

## Sources of grants

Every service tagged `phil_content_access.entitlements` is read, in the order of the tags, joined in a
`ChainEntitlements`, and wrapped in `RequestEntitlements`, which keeps the grants of a person for the length of a
request and is tagged `kernel.reset`. A source therefore reads its database at most once per person and request, even
for a page that lists many contents.

An application that changes a person's grants within a request — a purchase confirmed, an enrolment accepted — calls
`RequestEntitlements::forget($subject)` before deciding again.

## Facts of the application

```php
use Phil\ContentAccess\Viewer;
use Phil\ContentAccessBundle\Application\Contract\ContentFacts;
use Phil\ContentAccessBundle\Application\Contract\ProtectedContent;

final readonly class LessonFacts implements ContentFacts
{
    public function __construct(private Progress $progress)
    {
    }

    public function supports(ProtectedContent $content): bool
    {
        return $content instanceof Lesson;
    }

    public function factsFor(ProtectedContent $content, Viewer $viewer): array
    {
        \assert($content instanceof Lesson);

        return [
            'lesson.previous_done' => fn (): ?bool => null === $viewer->id ? null : $this->progress->completed($viewer->id, $content->previous),
        ];
    }
}
```

A rule reads the fact with the generic comparisons, such as `{"type": "fact.equals", "operands": {"fact":
"lesson.previous_done", "value": true}}`. A fact that costs a read is a closure: the rule calls it only when a condition
asks for it. Providers are asked only for a content that is not public at that instant.

## Condition types

A service implementing `ConditionType` and tagged `phil_content_access.condition_type` joins the registry the reader of
policies and the command use, after the generic comparisons and before the four types of access. Its name is unique: a
name already registered throws `InvalidConditionType` when the registry is first built. The tag is never added by
autoconfiguration, since the same type may serve the rules of another package.

## Subscriptions

When phil/commerce-subscription-bundle is enabled and `subscriptions` is true, `SubscriptionEntitlements` reads
`FeatureAccess` and gives each feature as a grant of the source `subscription`. `FeatureAccess` tells which features a
person holds now, not since when: each grant starts at the beginning of the current day, in UTC, and has no end, so that
an `access.feature` condition with `after_days` above zero never opens on a subscription, and one with `for_days` never
closes while the subscription holds the feature. An opening by seniority reads a source that knows the start, such as the
application's enrolments.
