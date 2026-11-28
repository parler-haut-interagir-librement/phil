# Usage

## The viewer

`TokenViewers`, the `ViewerProvider` of the bundle, builds the viewer of phil/content-access from Symfony Security:

- **who**: the user of the token, by `AccessSubject::accessId()` when the user class implements it, by the identifier
  Symfony knows them by otherwise; a token without a user, or no token, is an anonymous visitor;
- **roles**: those the token reaches through the role hierarchy; a role that is not an identifier of the library — a
  letter or digit, then letters, digits, `_`, `.`, `:`, `/` or `-`, 128 bytes at most — is left out, and only the first
  hundred are kept;
- **verified email domain**: what `AccessSubject::verifiedEmailDomain()` gives, null for any other user class;
- **address**: the client address of the main request, behind the trusted proxies.

An identifier or a domain the library refuses throws `InvalidViewer`, which names the field and never repeats the
value.

## Deciding: `ContentAccess`

```php
use Phil\ContentAccessBundle\Application\ContentAccess;

$decision = $contentAccess->decide($episode);                          // the viewer of the request
$decision = $contentAccess->decide($episode, ['quiz.passed' => true]); // with the caller's own facts
$decision = $contentAccess->decide($policy, [], $viewer);              // another viewer, such as in a command
```

`decide()` takes a `ProtectedContent` or an `AccessPolicy`. For a protected content, the providers of facts that support
it add their facts; a fact given twice — by two providers, or by a provider and the caller — throws `ConflictingFact`,
since which value a rule reads is never left to the order of the services. A name the library sets (`viewer.*`, `now`)
throws `ReservedFact`.

A content everyone reads at the clock's instant — public, or past the end of its early access — is decided without the
viewer and without the providers: nothing reads the session of the request, so that the response stays cacheable.

`visibleBlocks($decision, $blocks)` gives the blocks of a UJO (Universal JSON Output) document the decision lets
through: all but the cuts for the whole content, those before the first cut for a preview, none for a locked or hidden
content. `structuredData($content)` gives `isAccessibleForFree` and `hasPart` as an anonymous visitor meets the policy,
the same for every viewer.

## The voter

| Attribute | Granted when |
|---|---|
| `phil_content_access.read` (`ContentAccessVoter::READ`) | The viewer reads the whole content |
| `phil_content_access.view` (`ContentAccessVoter::VIEW`) | The content appears to the viewer: in full, as a preview or as a locked entry |

The subject is a `ProtectedContent` or an `AccessPolicy`; the voter abstains on anything else. The viewer is the user
of the token the voter is asked about, with the client address of the current request. A refusal adds the access and
the reason code of the decision to the vote, such as `Content access: preview (rule-failed).`, never the explanation of
the rule.

```php
#[IsGranted(ContentAccessVoter::VIEW, subject: 'episode', statusCode: 404)]
public function show(Episode $episode): Response
```

A hidden content is answered with a 404, as above, never with a 403: a 403 would tell that the content exists.

## The Twig functions

| Function | Gives |
|---|---|
| `content_access(content, facts = {})` | The `Decision` for the viewer of the request |
| `content_visible_blocks(decision, blocks)` | The blocks the decision lets through |
| `content_access_structured_data(content)` | The schema.org properties, to merge into the JSON-LD |

```twig
{% set decision = content_access(episode) %}
<article>
    {% for block in content_visible_blocks(decision, episode.document.blocks) %}
        {{ include('blocks/' ~ block.type ~ '.html.twig') }}
    {% endfor %}
    {% if decision.access.value == 'locked' or decision.access.value == 'preview' %}
        {{ include('access/locked.html.twig', {explanation: decision.explanation}) }}
    {% endif %}
</article>
<script type="application/ld+json">
    {{ {'@context': 'https://schema.org', '@type': 'Article'}|merge(content_access_structured_data(episode))|json_encode|raw }}
</script>
```

The reserved part is never in the page of a viewer without the right: a template renders only the blocks
`content_visible_blocks()` gives, so that nothing is hidden in CSS or JavaScript.

## The HTTP responses

```php
use Phil\ContentAccessBundle\Infrastructure\Http\DecisionResponses;

$decision = $contentAccess->decide($episode);
$responses->assertVisible($decision);       // a hidden content: NotFoundHttpException, without a message

$response = $this->render('episode.html.twig', ['episode' => $episode, 'decision' => $decision]);
$response->setPublic();
$response->setSharedMaxAge(3600);

return $responses->cache($response, $decision);
```

`assertVisible()` throws the same exception, without a message, as a controller throws for a content that does not
exist, so that the two responses cannot be told apart. `cache()` makes the response of a personal decision private and
never stored — `Cache-Control: private, no-store`, without `s-maxage` —, and leaves the headers of a decision the same
for everyone as the controller set them. The decisions the same for everyone — a public content, an early access ended —
never change later; one that changes at the end of an early access is personal.

## The command

```sh
php bin/console phil:content-access:lint-policy policies/gold.json policies/library.json
```

Each file is read, at most `max_policy_bytes` of it, and checked against the registry of the application — the generic
comparisons, the condition types of access and those the application tagged —; a valid policy prints its fingerprint,
the SHA-256 of its canonical JSON form: two policies that mean the same have the same fingerprint. A file that cannot be
read or a refused policy is reported with the reason, and the command fails once every file is checked.
