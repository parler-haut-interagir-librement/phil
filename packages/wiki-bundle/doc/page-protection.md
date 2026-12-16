# Page protection

`phil/page-protection` protects a page by gesture — editing, moving, deleting, creating — at a level of the
application's catalogue, with a reason and an end, and keeps a journal of it. With `page_protection.enabled`, the
bundle puts those protections before the application's policy: `ProtectedWikiPolicy` decorates the policy, and a
protection that stops the member refuses before the policy is asked.

```bash
composer require phil/page-protection
```

```yaml
# config/packages/phil_wiki.yaml
phil_wiki:
    page_protection:
        enabled: true
        viewers: App\Wiki\CourseViewers
```

The application registers the `ProtectionDecider` of `phil/page-protection`, with its store and its catalogue of
levels, and the `Protections` service its moderators protect through.

## What each action passes

| Action of the wiki | Gesture | Subject |
|---|---|---|
| `Edit`, `EditProtected` | `Gesture::Edit` | The identifier of the page |
| `Move` | `Gesture::Move` | The identifier of the page |
| `Delete` | `Gesture::Delete` | The identifier of the page |
| `Create` | `Gesture::Create` | `ProtectedWikiPolicy::titleSubject($wiki, $slug)`, a title kept from creation |
| `Read`, `Protect` | — | The application's policy alone |

```php
use Phil\PageProtection\Gesture;
use Phil\WikiBundle\Integration\PageProtection\ProtectedWikiPolicy;

$protections->protect($page->id(), Gesture::Edit, 'sysop', 'Edit war', $moderator, until: new DateTimeImmutable('+3 days'));
$protections->protect(ProtectedWikiPolicy::titleSubject('course-12', 'exam-answers'), Gesture::Create, 'sysop', 'Never again', $moderator);
```

Every edit passes the protection, autosaves and restorations included, since they ask the policy for `Edit`. A rename
that changes the slug passes the protection of the new title too, since it asks the policy for `Create`. The wiki
includes no page in another, so no protection cascades.

`Pages::protect()` keeps its own flag, which the policy reads for `EditProtected`: the two live side by side, and an
application that moves to `phil/page-protection` stops calling it.

## The members

A protection judges a `Viewer` of `phil/content-access`. `MemberViewers`, the default, gives a member their identifier
alone, and a visitor an anonymous viewer: a level that reads a trust level or a membership works with it, a level that
asks for a role needs the application's own viewers.

```php
use Phil\ContentAccess\Viewer;
use Phil\WikiBundle\Integration\PageProtection\WikiViewersInterface;

final readonly class CourseViewers implements WikiViewersInterface
{
    public function viewerOf(?string $member): Viewer
    {
        return null === $member ? Viewer::anonymous() : Viewer::member($member, $this->roles->of($member));
    }
}
```

## Showing it

The page template takes the decision of the reader, from `ProtectionDecider::decide()`, in its `protection` variable,
and says whether the page is protected, whether the reader may edit it, why and until when; see
[Templates](templates.md).
