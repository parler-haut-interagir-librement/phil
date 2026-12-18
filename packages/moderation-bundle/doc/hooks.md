# Hooks

## The submission of a content

A package calls `Submissions::submit($target, $author, $text)` when a member creates a content — a question, a forum
post, a listing, a comment —, before it publishes it:

```php
$submission = $submissions->submit(TargetReference::of('forum.post', $post->id), $author, $post->body);

match ($submission->verdict) {
    ScreeningVerdict::Block => throw new PostRefused(),
    ScreeningVerdict::Hold => $post->holdForModeration(),
    ScreeningVerdict::Allow, ScreeningVerdict::Flag => $post->publish($submission->text),
};
```

| Verdict | What happened | The package |
|---|---|---|
| `Allow` | Nothing to note | Publishes |
| `Flag` | A watched word asked to flag: a report waits, the content is out | Publishes |
| `Hold` | A watched word asked to hold, or the first-post sandbox held it: a report waits | Keeps it unpublished until `Approve` |
| `Block` | A watched word refused it; nothing reaches the queue | Refuses it |

`text` is the text to keep, a word replaced or censored by the watched words; `null` when no text was given.

## The first-post sandbox

For the target types of `sandbox.types`, the first content of a member waits in the queue (source `sandbox`, reason
`first-post`). **Approving a held first post takes its author out of the sandbox**; their later content is published
at once. Removing it leaves them in. The policy is a port, `SandboxPolicy`: an application that holds by another rule —
a count of approved posts, the age of the account — replaces it.

## The watched words

`WordScreen` reads a text and answers a `Screening`: a verdict, the text to keep and the words that matched, which the
report keeps as its comment. The default, `NoWordScreen`, lets everything through; `phil/watched-words` brings the
adapter that blocks, censors, holds, flags, replaces, links and tags.

## Temporary hiding by trusted members

`TemporaryHides::hide($target, $comment)` lets a member of a high trust level hide a content at once: the target's
package hides it, and a report waits (source `trusted_hide`, reason `hidden-by-member`), where a moderator restores it
or confirms it. Who is trusted is a port, `TrustedHiders`; the default trusts nobody, and
`phil/trust-levels-bundle` brings the adapter. `mayHide()` says whether the current member may.

## Hiding for review after reports

With `review_hold.reports` set, a member's report that brings the open reports from distinct members to that number
hides the content until the moderation reviews it: a report of the bundle joins the queue (source `review_threshold`),
with the reason most of the reports gave — between equals, the one given first —, then the target's package hides the
content, and any deferral of the target ends. The reports of the watched words, of the sandbox and of trusted members
do not count, and a content already hidden for review or by a trusted member is not hidden again. Every decision closes
the reports, so the count starts again after one: a moderator restores the content, or confirms the hiding.

The author reads why, and nobody else: `phil_moderation_review_hold(type, id)` gives the reason and the moment to the
author of the content, `null` to anyone else, never who reported nor how many. The template
`@PhilModeration/_review_hold.html.twig` shows it:

```twig
{{ include('@PhilModeration/_review_hold.html.twig', {type: 'forum.post', id: post.id}) }}
```

Off by default: a number of reports from members is a signal a group can reach on purpose, which a site weighs before
setting it.

## Profiles

When the application gives a `MemberProfiles` service, the profiles become a target of type `profile`, its
identifier the member's: a profile is reported, held and decided on like any content. `Hide` hides the public profile
or resets its display name, avatar and description, `Restore` shows it again, `Remove` empties them — as the
application implements them.
