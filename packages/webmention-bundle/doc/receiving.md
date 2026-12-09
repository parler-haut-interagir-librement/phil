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
| Another status than `2xx`, or nothing | Rejected if it was never verified; kept as it was otherwise, so that a site down for an hour does not erase what it said |
| `2xx`, without a link to the target | Rejected, or gone when it was verified before |
| `2xx`, with a link to the target | Approved or held, as the approval policy says, unless a moderator decided already |

An HTML page links to the target when an `a` or `area` element names it by `href`, or an `img`, `video`, `audio`,
`source` or `iframe` element by `src`, once resolved against the address that answered; fragments are left out of
the comparison. A plain text page links to it when it holds its address as written. A page longer than `max_bytes` is
read to that point only.

## What is read of a source

The facts come from the first `h-entry` of the page, and only from it:

| Fact | Read from |
|---|---|
| Kind | The first `u-in-reply-to`, `u-like-of`, `u-repost-of` or `u-bookmark-of` link to the target: reply, like, repost, bookmark; a plain mention otherwise |
| Author | Its `p-author`: an `h-card`'s `p-name` and `u-url`, or the property's own text and link; never another `h-card` of the page, which may be another person's |
| Excerpt | Its `e-content` or `p-content`, else its `p-summary`, else its `p-name`, as text, 500 characters at most |
| Date | Its `dt-published`, its `datetime` or its text, when it is an ISO 8601 date |

Every text is kept as text: invalid UTF-8 replaced, control and format characters dropped, white space collapsed. The
author's name is 100 characters at most, their address kept only when it is public. Their photo is not kept.

## Showing and moderating

| Call | Does |
|---|---|
| `Mentions::shownFor($target)` | The approved mentions of a page, the oldest received first |
| `Mentions::held($limit)` | The mentions waiting for a moderator |
| `Mentions::decide($id, true)` / `decide($id, false)` | Approves or refuses a mention; later verifications keep the decision |
| `Mentions::forget($id)` | Erases a mention, its author's name and address with it |

A template shows what it wants of a `Mention`: `kind`, `author->name`, `author->url`, `content`, `published`, `source`.
Every text is plain: let Twig escape it. A link to the source or the author should carry `rel="nofollow ugc"`.

`forget()` lets the same source send its mention again; a moderator who never wants it shown refuses it instead. A
mention gone or rejected stays in the table until it is forgotten: an application that keeps them for a while only
forgets them on a schedule.
