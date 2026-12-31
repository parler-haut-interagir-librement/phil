# Privacy requests

A mention keeps the name, the address and some words of someone who has no account on the site. With
`phil/privacy-bundle` 0.6.4 or later installed, `WebmentionPrivacy` takes part in the access and erasure requests as the
module `webmention`, with nothing to configure.

## Whose mentions

A person is known here by the address of their pages alone. The mentions of `https://host.example/~ada` are those whose
author or whose source is at this address or under it: `/~ada/notes/1`, never `/~adam`. The scheme is ignored, a
subdomain is another address, and an address with a query, as `/?author=3`, covers itself only.

By default the identifier of the request is that address, and any other identifier has no mention. An application that
keeps the sites of its members writes a `MentionSubjects`:

```php
use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Contract\MentionSubjects;

final readonly class MemberSites implements MentionSubjects
{
    public function __construct(private Members $members)
    {
    }

    public function addressesOf(string $subject): array
    {
        return array_map(Url::fromString(...), $this->members->verifiedSitesOf($subject));
    }
}
```

```yaml
phil_webmention:
    privacy:
        subjects: App\Privacy\MemberSites
```

**An address is a claim**: check that the person holds it before you answer. On a shared host, give their page, not
the host: `https://host.example/` covers everyone who writes there.

## What a request does

| Request | Answer |
|---|---|
| Access | `mentions`: the source, the target, the kind, the author, the excerpt and the dates of each; not its status, nor what a moderator decided |
| Erasure | The rows are deleted, whatever their status, and the comments the replies became with them; the report says `phil_webmention_mentions`, deleted |

The same source may send its mention again after the erasure. When it must never be shown, refuse the mention instead of
erasing it.

Without `phil/privacy-bundle`, build `new AuthorMentions($store, $mentions)`, and call `of()` or `forget()` with the
addresses.
