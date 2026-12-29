# Verification

## Rights

The library decides no right: the application answers for each content and each language.

```php
namespace App\Content;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Infrastructure\Security\ContentPermission;
use Phil\ContentExpiry\Action\TrashContent;
use Phil\ContentExpiry\Contract\ExpiryAccess;
use Phil\ContentExpiry\Contract\PlanOperation;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class SymfonyExpiryAccess implements ExpiryAccess
{
    private const array SECTIONS = ['news', 'archives'];

    public function __construct(private Security $security)
    {
    }

    #[Override]
    public function mayVerify(string $actor, Publication $publication, ?string $reviewer): bool
    {
        return $actor === $reviewer || $this->security->isGranted(ContentPermission::Publish->value, $publication->reference);
    }

    #[Override]
    public function mayPlan(string $actor, Publication $publication, PlanOperation $operation, ?string $action, ?string $target): bool
    {
        $right = match (true) {
            PlanOperation::Assign === $operation => ContentPermission::Save,
            TrashContent::NAME === $action => ContentPermission::Delete,
            default => ContentPermission::Publish,
        };

        return $this->security->isGranted($right->value, $publication->reference)
            && (PlanOperation::Expire !== $operation || null === $target || \in_array($target, self::SECTIONS, true));
    }
}
```

A date does at its hour what the person could not do by hand: nobody is signed in then, and no right is asked again. So
`mayPlan()` receives the operation, and the action and its target:

| Operation | When | Right to ask for |
|---|---|---|
| `Assign` | `Reviews::assign()` | To edit the content |
| `Embargo`, `LiftEmbargo` | `ExpiryPlanner::embargo()`, `liftEmbargo()` | To publish it |
| `Expire` | `ExpiryPlanner::expireAt()`, with the action that will be applied | To delete it for `trash`, to publish it for the others |
| `Keep` | `ExpiryPlanner::keep()`, or `expireAt()` in place of another action or target, with the one given up | The same |

The library checks that the application offers the action, but knows nothing of the target: compare it with the sections
this person may use, here `SECTIONS`.

A person is a stable identifier — a UUID —, never an email address.

## A reviewer

```php
$reviews->assign($actor, $page, $reviewer);
$reviews->assign($actor, $page, $reviewer, everyDays: 90); // in place of the delay of the kind
$reviews->assign($actor, $page, null);                     // nobody any more
```

## Attesting a content

```php
$reviews->verify($actor, $page, version: 7);
```

The version is the one online when the person read the page, `ExpiryState::$liveVersion`. When another one has been
published in the meantime, `ContentChanged` is thrown: nobody attests what they have not read.

## Attesting several languages

```php
$report = $reviews->verifyLanguages($actor, $reference, ['fr' => 7, 'en' => 5]);

$report->verified; // the records, by language
$report->refused;  // the exceptions, by language
$report->pending;  // ['es']: not selected, it keeps its own date
```

Each language is checked for its own right and its own version; one refused stops no other.

## Reminders

`Reminders::run()`, which the command calls, dispatches a `ReviewReminder` when a verification lapses soon, then a
second one, with `isOverdue`, once it has lapsed. The application's listener writes to the reviewer; `$reviewer` is
`null` when nobody answers for the content.

A content that is offline is neither verified nor reminded. Its delay is left out, then counted again from its last
verification once it is online.

Each reminder is marked sent before it is sent: two runs at once send it once. When a listener throws, it is logged and
due again at the next run, ahead of the others. After five failures, or the `$maxAttempts` given to `Reminders`, it is
given up on: the log, the command and the panel of the reviewer say so. The second reminder is still tried. Reminders
start again when someone saves the reviewer or verifies the content.

## Personal data

The store keeps the identifier of the reviewer and of the last person who verified each content.
`PersonalData::export()` gives what concerns a person, `PersonalData::forget()` takes their identifier out: the
contents stay verified, without a name. An audit trail follows its own rules.
