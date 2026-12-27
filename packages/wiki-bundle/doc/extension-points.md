# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Decide who reads, creates, edits, moves, deletes and protects | Implement `WikiPolicyInterface` and name it in `policy` |
| Give the addresses of the pages to the link renderer | Implement `PageUrlsInterface` and name it in `page_urls`, or name two routes in `routes` |
| Protect pages by level, with a reason and an end | Enable `page_protection` and protect through `phil/page-protection`, see [Page protection](page-protection.md); give the levels of a member with `page_protection.viewers` |
| Render the pages | Render the templates of `@PhilWiki` from your controllers, see [Templates](templates.md), or write your own |
| Keep the pages elsewhere | Implement `WikiRepositoryInterface` and alias it to your service; implement `PageLockInterface` too when several processes save the pages |
| React to a change | Listen to `PageCreated`, `PageRevised`, `PageMoved`, `PageProtected` or `PageDeleted` |
| Save the blocks of other resources of `phil/edit-lock-bundle` | Name their block store in `edit_lock.next` |
| Read the text of other block types | Use the keys `text`, `content`, `caption`, `title` or `message` in their data |

## The policy

```php
final readonly class CoursePolicy implements WikiPolicyInterface
{
    public function allows(WikiAction $action, ?string $member, string $wiki, ?Page $page = null): bool
    {
        // $member is null for a visitor, who only ever reads; $page is the page about to be created, not saved yet,
        // when creating, and null when listing
    }
}
```

It is called on every request and holds no state between calls. A visitor is refused every action but reading,
whatever the policy answers.

## The events

The events carry identifiers only, so that a listener reads what it needs, and a Messenger message built from one
carries no content.
