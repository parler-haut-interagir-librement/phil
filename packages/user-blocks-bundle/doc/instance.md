# Measures of the instance

The administrators mute or ignore a group or a domain — a federated server that floods the site, a group of trolls —
for every member at once. Each member may lift it for themselves, from their settings page, and take it back later,
as Mbin and Lemmy allow.

## How they count

`UserBlocks` reads the members' measures through `InstanceAwareUserBlocksStore`, which adds those of the instance to
the two reads that judge content and notifications:

- `viewerFilter()` sees each measure of the instance as one the viewer holds, unless they lifted it;
- `recipientsToNotify()` leaves out a recipient bound by a measure of the instance on the content's group or domain.

`UserBlocks::restrictionsOf()` reads the same store, so it gives the measures of the instance as if the member held them,
and `lift()` cannot lift those: for the list of what a member took, read `UserBlocksStoreInterface`, as the settings page
does.

A member's own measure on the same target wins: a member who mutes a domain the instance ignores sees its content
again. An own measure that ended still wins until the purge removes it.

Lifting, replacing and counting a member's measures ignore the instance: a member never lifts a measure of the
instance with `UserBlocks::lift()`, and those measures do not count toward the 10,000 a member may hold.

## What the instance does not take

- A measure on a member: banning a member is moderation's decision, with its own record and appeal.
- A block: only a member blocks another member.
- More than 1,000 measures: every check of a page reads them all.

`InstanceBlockRefused` says why.

## Taking and removing them

Until an administration page takes them, the command does:

```console
$ bin/console phil:user-blocks:instance                                  # lists them
$ bin/console phil:user-blocks:instance domain spam.example --level=ignore
$ bin/console phil:user-blocks:instance domain spam.example --remove
```

In code, `InstanceBlocks` is a public service: `take()`, `remove()`, `all()`, `on()`, and for a member `liftFor()`,
`restoreFor()` and `isLiftedBy()`. Removing a measure drops every lift of it.

## Turning them off

```yaml
phil_user_blocks:
    instance:
        enabled: false
```

`UserBlocks` then reads the members' store alone, and neither `InstanceBlocks` nor the command is registered. The lifts already
kept stay in their table: the export and the erasure of phil/privacy-bundle still read them. Without that bundle, also call
`InstanceBlocksStoreInterface::forget()` when an account is erased.
