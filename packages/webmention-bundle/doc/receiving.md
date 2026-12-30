# Receiving

## The endpoint

The endpoint takes `source` and `target`, form-encoded, in a body of 8 KiB at most, read before anything else. It
answers in plain text:

| Status | When |
|---|---|
| `202` | The mention is kept, due for verification; the same pair sent again is made due again |
| `400` | A parameter is missing, an address is not a public `http` or `https` one, both are the same page, or the target is not a page of `hosts` |
| `413` | The body is longer than 8 KiB |
| `415` | The body is not `application/x-www-form-urlencoded` |
| `429` | `max_due` mentions wait for verification already; `Retry-After: 3600` |

The source must be a public address: no IP address, no `localhost`, no user name. The target may be a `localhost`
address, for a site in development, when `hosts` names `localhost`. Two addresses that differ only by their fragment
are the same page. `Receiver::receive()` does the same checks for an application that receives otherwise.

## The verification

`phil:webmention:verify`, or `Verifier::verifyDue()`, reads the source of each mention due, the oldest first, through
`phil/safe-http`: the address and each redirect are public, the time, the bytes (`max_bytes`) and the redirects are
bounded, and only HTML, XHTML and plain text are read. Then:

| The source answers | The mention becomes |
|---|---|
| `410` | Gone |
| Another status than `2xx`, nothing, or a page too costly to read | Rejected if it was never verified; kept as it was otherwise, so that a site down for an hour does not erase what it said |
| `2xx`, without a link to the target | Rejected, or gone when it was verified before |
| `2xx`, with a link to the target | Approved or held, as the approval policy says, unless a moderator decided already |

A mention a moderator refused stays refused, whatever its source answers. A decision or an erasure made while the source
is read stands.

An HTML page links to the target when an `a` or `area` element names it by `href`, or an `img`, `video`, `audio`,
`source` or `iframe` element by `src`, once resolved against the address that answered; fragments are left out of
the comparison. A plain text page links to it when it holds its address as written. A page longer than `max_bytes` is
read to that point only.

A few KiB of HTML can ask for hundreds of MiB once parsed. `HtmlGuard` of `phil/safe-http` tells so before the page is
parsed, and such a page is too costly to read, whatever `max_bytes`.

Each verification is written in the store before the source is read. When one kills its process — out of memory, or
stopped by the system —, its mention passes behind the others, and after three of them its source counts as one that
does not answer. A mention whose verification started less than 5 minutes ago is left to the process that verifies it:
two passes may overlap.

## What is read of a source

The facts come from the first `h-entry` of the page, and only from it:

| Fact | Read from |
|---|---|
| Kind | The first `u-in-reply-to`, `u-like-of`, `u-repost-of` or `u-bookmark-of` link to the target: reply, like, repost, bookmark; a reply when the entry answers another page; a plain mention otherwise |
| Parent | The first `u-in-reply-to` that is neither the target nor the page itself: the reply this one answers, such as a comment of a thread that Bridgy relays |
| Author | Its `p-author`: an `h-card`'s `p-name` and `u-url`, or the property's own text and link; never another `h-card` of the page, which may be another person's |
| Excerpt | Its `e-content` or `p-content`, else its `p-summary`, else its `p-name`, as text, 500 characters at most |
| Date | Its `dt-published`, its `datetime` or its text, when it is an ISO 8601 date of the years 1 to 9999; kept in UTC |

Every text is kept as text: invalid UTF-8 replaced, control and format characters dropped, white space collapsed. The
author's name is 100 characters at most, their address kept only when it is public. Their photo is not kept.

## Showing and moderating

| Call | Does |
|---|---|
| `Mentions::shownFor($target)` | The approved mentions of a page, the oldest received first |
| `Mentions::threadsFor($target)` | The same mentions as threads: each `MentionThread` holds a mention and the replies that answer it |
| `Mentions::held($limit)` | The mentions waiting for a moderator |
| `Mentions::decide($id, true)` / `decide($id, false)` | Approves or refuses a mention; later verifications keep the decision |
| `Mentions::forget($id)` | Erases a mention, its author's name and address with it |

A template shows what it wants of a `Mention`: `kind`, `author->name`, `author->url`, `content`, `published`, `source`.
Every text is plain: let Twig escape it. A link to the source or the author should carry `rel="nofollow ugc"`.

`forget()` lets the same source send its mention again; a moderator who never wants it shown refuses it instead.

## Threads

A reply whose parent is the page of another shown mention of the same target is shown under it, whatever order they
arrived in: `threadsFor()` rebuilds the threads at each call, so a reply received before its parent joins it as soon as
the parent is shown. Until then, and whenever its parent is held, refused or gone, the reply stands alone. Each mention
appears once, even in a cycle of replies, which starts at its oldest.

## The purge

A rejected or gone mention keeps the address, and maybe the name, of someone who never asked to be shown here.
`phil:webmention:purge`, or `Retention::purge()`, erases those whose last verification — or reception, when none read
their source — is older than `retention_days`, 30 by default, as the Quebec Law 25 asks of personal information whose
purpose is fulfilled. A held, shown or refused mention is never purged, nor one sent again and due. Run it daily:

```sh
bin/console phil:webmention:purge
```

## Events

When an event dispatcher is registered, `Verifier` and `Mentions` tell each change that crosses a line, once:

| Event | When |
|---|---|
| `MentionHeld` | A mention starts waiting for a moderator |
| `MentionShown` | A mention becomes shown: approved at its verification, or by a moderator |
| `MentionWithdrawn` | A shown mention stops being shown: refused, gone, or erased; the event holds it as it was shown |

## With phil/moderation-bundle

When `PhilModerationBundle` is registered, the mentions are its target `webmention`: each held mention waits in its one
queue, filed as the sandbox files a member's first post, and the queue shows where it comes from and its excerpt.
Approving or restoring it shows it; hiding or removing it refuses it, so that the same source sending it again stays
hidden. A rejected or gone mention no longer exists for the queue.

## With phil/comments-bundle

When `PhilCommentsBundle` is registered and `comments.subjects` names a `CommentSubjects`, each shown reply becomes a
comment of the resource that service gives its page, by the author `webmention:<mention id>`: its excerpt, then the
address of its source. Likes, reposts, bookmarks and plain mentions stay mentions.

- A reply to a reply already copied answers it in the same thread; otherwise it opens a thread on the page.
- When a parent arrives after its replies, their comments move into its thread: each reply appears once.
- A withdrawn reply has its comment deleted, even on a page that takes no more comments.

The application's `CommentPolicy` must let the `webmention` authors comment on these resources; a refusal is logged
as a warning and the reply stays a mention. `MentionAuthors::name()` gives the name its `AuthorDirectory` shows for
them. A comment keeps the excerpt of the reply when it was shown: a later verification does not edit it.
