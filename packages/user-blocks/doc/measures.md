# Measures

A member — the **owner** — takes a measure against a **target**: a member, a group or a domain. They hold one measure
per target at most; taking another replaces it.

## Mute, ignore, block

Each measure holds the one before it.

| Measure | Notifications from the target | The target's content | Interactions |
|---|---|---|---|
| `RestrictionLevel::Mute` | None | Shown | Allowed |
| `RestrictionLevel::Ignore` | None | Hidden | The target's direct messages to the owner are refused |
| `RestrictionLevel::Block` | None | Hidden | Every interaction between the two is refused, both ways |

```php
$blocks->mute('ada', 'bob');
$blocks->ignore('ada', 'bob', until: new DateTimeImmutable('+30 days'));
$blocks->block('ada', 'bob');
```

The interactions are those of `Interaction`: a mention, a reply, a reaction, a direct message, a follow, an invitation.
A block refuses them all, whoever acts: the blocked member cannot reply to the owner, and the owner cannot reply to
them while the block holds.

A member never mutes, ignores or blocks themselves: `SelfRestrictionRefused`.

## Groups and domains

A group names a place where content is posted: a forum section, a group, a space, a channel. A domain is the host of a
link, or of the server an author comes from; it counts for every host under it, so that muting `example.com` mutes
`news.example.com` and not `badexample.com`.

```php
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\Url\Url;

$blocks->restrict('ada', Target::group('forum/off-topic'), RestrictionLevel::Ignore);
$blocks->restrict('ada', Target::domain('example.com'), RestrictionLevel::Mute);
$blocks->restrict('ada', Target::domainOf(Url::fromString($link)), RestrictionLevel::Ignore);
```

A group or a domain is muted or ignored, never blocked: there is nobody to refuse an interaction from. A domain is a
host in its ASCII form, read in lowercase without its trailing dot; an address given as text is read by `phil/url`
first, as `Target::domainOf()` does, never parsed by hand.

## How long a measure lasts

A measure lasts for good, or until a moment after now, excluded. A measure that ended is no longer read, but stays in
the store until `purgeExpired()` removes it, which a scheduled task calls; it dispatches nothing.

## Limits

A member holds 10 000 restrictions at most, the ended ones included until they are purged: one more is refused with
`RestrictionLimitReached`. Replacing a measure the member already holds is always allowed.

## What the owner sees

`restrictionsOf()` gives the owner's active measures, in the order they were taken, of one kind of target or of all,
for their settings page and the export of their data. `restrictionOn()` gives the one they hold on a target, if any.
`lift()` removes a measure and says whether there was one.

The target never sees any of it: show neither a count of members who block someone nor a hint that a measure exists.
