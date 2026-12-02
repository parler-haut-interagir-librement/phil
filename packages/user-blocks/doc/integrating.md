# Integrating a feature

Each feature asks the same service. The examples use `$blocks`, the `UserBlocks` service.

## Before an interaction

Ask before a reply, a mention, a reaction, a direct message, a follow or an invitation is recorded:

```php
use Phil\UserBlocks\Interaction;

if (!$blocks->canInteract($actor, $recipient, Interaction::Message)) {
    // Refuse in words that do not say a measure exists: "This member cannot receive your message."
}
```

One read of the store. A block, by either member, refuses every interaction; an ignore by the recipient refuses the
actor's direct messages.

When a member blocks another, listen to `RestrictionAdded` with `RestrictionLevel::Block` to undo what already joins
them: a follow, a pending invitation, a conversation request.

## Before a notification

Describe what happened as a `Content` — its author is the member who acted, its text what the notification shows, its
groups and its domains those of the content —, then keep the recipients to notify:

```php
use Phil\UserBlocks\Content;

$content = new Content($reply->authorId, $reply->text, [$thread->sectionId], $linkHosts);
$recipients = $blocks->recipientsToNotify($content, $mentionedMemberIds);
```

A recipient is left out when they mute, ignore or block the author, the group or one of the domains, when a hiding
filter of their notifications matches the text, or when the author blocks them. The author is never notified of their
own content. Three reads of the store, for up to 1 000 recipients at once: check a larger audience in batches.
`notifies()` answers for one recipient.

## Showing a page

Compile the viewer's measures and filters once per request, then judge each piece:

```php
use Phil\UserBlocks\Context;

$filter = $blocks->viewerFilter($viewerId);

foreach ($posts as $post) {
    $verdict = $filter->decide(new Content($post->authorId, $post->text, [$post->sectionId], $post->hosts), Context::Discussion);

    // $verdict->visibility: Show, Warn (with $verdict->filters, the titles) or Hide (with $verdict->because)
}
```

The viewer's own content always shows. An ignored author, group or domain hides first, then a hiding filter of the
context, then the warning filters of the context, all named. `HiddenBecause` tells the viewer why — "You ignore this
member", "Hidden by your filter Spoilers" — and lets them reveal the piece once; it is their own choice, never shown to
anyone else.

A `ViewerFilter` holds the measures active when it was compiled. Never keep one in a service or a cache shared between
requests: it would outlive the request and the measures it read.

## Forgetting an account

When a member's account is erased, `forgetMember()` removes every measure they hold, every one held on them as a
member, and their keyword filters.

## Purging

`purgeExpired()` removes the measures and filters that ended, and says how many. Call it from a scheduled task, daily
for instance; until then, the ended ones are no longer read.
