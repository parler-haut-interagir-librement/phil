# Receiving mail

## The port

Every input goes through `InboundMailReceiver`:

| Method | What it does |
|---|---|
| `receive($raw, $recipients)` | Keeps the message and processes it at once; returns a `Receipt` |
| `keep($raw, $recipients)` | Keeps the message for a later `process()`; returns its key and whether it is new (`Kept`) |
| `process($key)` | Reads, routes, screens and hands to its handler the message kept under the key; returns a `Receipt` |

`$recipients` are the envelope recipients the input knows — those the mail server delivered to. When an input gives
none, the addressees of the message (`To` and `Cc`) take their place. A message larger than `max_bytes`, or a recipient
that is not an address, is refused with `InvalidStoredMessage`.

A `Receipt` says what became of the message (`Outcome`), its key, the name of its route and the reasons (`Reason`):

| Outcome | When |
|---|---|
| `Delivered` | Handed to its route's handler |
| `Held` | Handed to its route's handler marked held, with the reasons |
| `Rejected` | Refused: the handler never sees it |
| `Ignored` | Sent by a program, or already incinerated |
| `Unrouted` | No route takes any of its recipients |
| `Duplicate` | A message of the same key was already received |

## A mail server's pipe

`phil:inbound-mail:receive` reads one message on its standard input, at most `max_bytes` plus one byte, with its
envelope recipients as `--recipient` options, and answers the mail server in the codes of `sysexits.h`:

| Code | When |
|---|---|
| 0 | The message is kept and screened, rejected included, so that no bounce goes back to a forged sender |
| 65 | The message is too large, or a recipient is not an address |
| 67 | No route takes the message: the mail server bounces it as an unknown user |
| 75 | The store or the handler failed: the mail server tries again later |

## A relay that posts

`RawMimeRequestParser` receives the messages a relay posts to the route of Symfony's Webhook component:

```http
POST /webhook/phil_inbound_mail
Content-Type: message/rfc822
Phil-Inbound-Recipients: support@example.org, sales@example.org
Phil-Inbound-Signature: t=1764842400,v1=5f2c…

From: Ada <ada@example.net>
…
```

The signature is the HMAC-SHA256, in lowercase hexadecimal, of the time, the recipients header as sent and the body,
joined by line feeds, under a key derived from the webhook's secret by HKDF-SHA256 to 32 bytes with the label
`phil_inbound_mail.webhook`:

```php
$key = hash_hkdf('sha256', $secret, 32, 'phil_inbound_mail.webhook');
$signature = 't='.$time.',v1='.hash_hmac('sha256', $time."\n".$recipients."\n".$body, $key);
```

The secret is at least 32 bytes. A signature older or newer than `webhook.tolerance` seconds, a body that is not a
`message/rfc822`, a body larger than `max_bytes` (read to one byte past it, whatever `Content-Length` says) and a
recipient that is not an address are refused, with 401, 415, 413 and 400.

The parser keeps the message before it answers 202, and the remote event it gives carries the key alone, so that the
message bus never holds an address or a line of the message. `InboundMailConsumer` processes it by its key, in the
request or in a worker, as the application routes the Webhook component's messages. A message already kept gives the
event `duplicate`, which the consumer ignores.

## Providers' webhooks

The parsers of three providers keep the raw message the same way, and give the same remote events to
`InboundMailConsumer`. Each has a webhook name of its own, and the webhook's secret says what it checks:

| Webhook | Parser | Secret | What is posted |
|---|---|---|---|
| `phil_inbound_mail_postmark` | `PostmarkRequestParser` | `user:password` of the URL's basic authentication, at least 32 bytes | Postmark's JSON, with *Include raw email content* on: `RawEmail` and `OriginalRecipient` |
| `phil_inbound_mail_mailgun_mime` | `MailgunRequestParser` | Mailgun's HTTP webhook signing key | A route's `forward()` to a URL ending in `mime`: `body-mime` and `recipient`, signed by `timestamp`, `token` and `signature` |
| `phil_inbound_mail_ses` | `SesRequestParser` | The ARNs of the SNS topics allowed, separated by commas | SNS notifications of SES's *SNS action*, in Base64 or UTF-8 |

Postmark's credentials are compared in constant time. Mailgun's signature is the HMAC-SHA256 of the timestamp and the
token, and a timestamp outside `webhook.tolerance` is refused. SNS's messages are signed with the RSA key of a
certificate fetched from `sns.<region>.amazonaws.com` over HTTPS and kept for the parser's life, versions 1 (SHA1) and
2 (SHA256) both checked; a topic that is not in the secret is refused before any fetch. A subscription confirmation
of an allowed topic is confirmed by fetching its `SubscribeURL`, and a notification other than `Received` is passed
over. A message SES stored in S3, larger than 150 KB, comes without content and is refused with 422: its action
writes to S3, which the application reads.

## An IMAP mailbox

With `imap`, `phil:inbound-mail:fetch` reads the unread messages of a folder over implicit TLS, the server's certificate
checked, without PHP's IMAP extension, up to `imap.limit` at a time. Each message is kept, then marked read — or
deleted with `imap.delete` —, then processed: a message the store refuses is marked too, so that it does not come back
at every reading; a handler that fails leaves the message kept and not processed, and the command fails. Run it on a
schedule, every minute for instance, with Symfony's Scheduler or cron.

## Processed or not

The store notes a message processed once its outcome is known. A message that comes back — fetched, piped or posted
again — is processed again if it never was, such as after a handler failed; a message processed is a duplicate.
`phil:inbound-mail:replay` processes messages again: those of the keys it is given, or with `--unprocessed` those
received longer ago than `--older-than` (`PT15M`) and never processed, at most `--limit` (100, up to 1,000).

## The key and the store

The key of a message is the SHA-256 of its `Message-ID` and its recipients, so that a message fetched twice, or posted
again by a relay that retries, is the same message; a message without `Message-ID` is keyed by its octets. The store
keeps one message per key: the first one wins.

`FilesystemRawMessageStore` writes one file per key, in a subdirectory of its first two characters, readable by its
owner only, its modification time the moment the message arrived. The file is written beside its place and linked
into it, so that two workers keep a message once and nothing reads a file half written. Sealed through the
KeyManagement component, the file holds a fresh data key wrapped by the master key, and opens only under its own key:
a file copied under another key does not open.

`phil:inbound-mail:incinerate` removes the messages received longer ago than `store.retention`. A message incinerated
before it was processed is ignored with the reason `Incinerated`.

## Routes

A route takes the messages of an address and of every sub-address of it — `support@example.org` takes
`support+orders@example.org`, the sub-address `orders` handed to the handler —, or of every address of a domain
(`*@example.org`). Addresses are compared in lowercase. The routes are tried in their order and the first that takes
one of the recipients wins.

## The screening

The checks are made in this order:

1. A message whose `Auto-Submitted` is not `no` is ignored: answering a program can start a loop.
2. A message no route takes is unrouted.
3. The `Authentication-Results` of the trusted servers give a verdict for the author's domain, the domain of the
   message's only `From` address:
   - **fail** when DMARC failed — the message is rejected;
   - **pass** when DMARC passed for the author's domain, or DKIM or SPF passed for the author's domain or a parent of
     it;
   - **none** otherwise, or when the message has no `From` or several — the message is held, or rejected when
     `unauthenticated` is `reject`.
4. An authenticated author the sender directory does not know is held, rejected or accepted, as `unknown_sender` says.
5. A recipient that carries a reply token whose signature is wrong holds the message.
6. A message a limit of the reader cut holds the message, `truncated`, and so does one that another program could read
   otherwise, such as a multipart with two boundaries: an attachment could be hidden in it. A message whose parts nest
   deeper than `max_depth` holds it, `too_deeply_nested`, so that a moderator tells a message built to nest from a large
   one.
7. Each attachment is scanned, those of a forwarded message (`message/rfc822`) too: an infected one rejects the
   message, one that could not be scanned holds it.

A rejected message stops there; its attachments are not scanned. Every other message reaches its handler, held when a
check failed, with each reason once in the order found.

Without the public suffix list, a domain aligns with the author's only when it is the same or a parent of it: a parent
controls its subdomains, never the reverse, so `example.org` speaks for `news.example.org`, while neither a child nor a
sibling — two sites of one hosting service — speaks for another. With `public_suffix_list`, two domains align when
their organizational domains are the same, as DMARC's relaxed alignment says (RFC 7489): `mail.example.co.uk` and
`news.example.co.uk` both belong to `example.co.uk`, while two sites under a public suffix such as `github.io` stay
apart. Internationalized domains are compared in their ASCII form. A DMARC result of the trusted server is read
first.

## Reply addresses

With `reply_secret`, `ReplyAddresses` writes and reads addresses that carry a thread:

```php
$replyTo = $replyAddresses->for('support@example.org', 'ticket-42');
// support+r-ticket-42-3f1c0a9b7d2e5f60@example.org
```

The signature is an HMAC-SHA256 of the base address and the thread, cut to 64 bits, under a key derived from the
secret. A thread is 1 to 36 lowercase letters, digits and hyphens — a UUID fits —, and everything is lowercase, since
servers on the way may lower the local part. A local part longer than the 64 characters SMTP allows is refused. A reply
to such an address gives the handler `$message->thread`; a forged one is held.

## The message a handler receives

A handler implements `InboundMailHandlerInterface` and receives a `Delivery`: the message, the route it took (`route`,
with the recipient and its sub-address), whether it is `held`, and the `reasons`. The `InboundMessage`:

| Property | What it holds |
|---|---|
| `key`, `receivedAt` | The key of the message and when it arrived |
| `recipients` | The envelope recipients, or the addressees |
| `from` | The first `From` mailbox, as written |
| `subject` | The decoded subject |
| `messageId`, `inReplyTo`, `references` | The identifiers, without angle brackets; the last 100 references |
| `thread` | The thread of a signed reply address |
| `text`, `html` | The text and the HTML of the message, neither run nor cleaned |
| `reply` | The text without the quoted message or the signature |
| `attachments` | Every attachment with its scan and decision; `keptAttachments()` lists those the scan policy keeps |
| `attachments[].provenance` | The forwarded messages an attachment came through, outermost first: author, subject, `Message-ID` and date as written |
| `authentication`, `verdict` | The trusted results and their verdict |
| `part` | The message read by phil/mime-reader |

`threadSubject()` gives the subject without its reply and forward prefixes (`Re:`, `Fwd:`, `TR :`, `RÉF :`, `AW:`,
`SV:`, `Re[2]:` and others, repeated), its spaces collapsed, in lowercase: two messages of one thread probably share
it. `ThreadSubject::same()` compares two subjects so; an empty subject matches none.

The reply is cut at the first quote header (`On … wrote:`, `Le … a écrit :`, on one line or two), forward or
original-message separator, Outlook header block (`From:` then `Sent:`, `De :` then `Envoyé :`), line of underscores,
signature delimiter (two hyphens and a space), or block of quoted lines that runs to the end. A quote header does
not cut when the message it announces is quoted with `>` and text follows a quoted line, before any other of these
marks: the reply is written between the quotes, and keeps them. When the cut leaves nothing, as in a reply written under
the quote, the whole text is the reply.

A message may be handed twice — a worker stopped, a delivery retried —: a handler creates its content once per key. An
exception it throws goes through and leaves the message in the store; the pipe answers 75 and the mail server tries
again. Keep the key and the content in one transaction, both or neither, or a failure between the two files the message
twice or never; `HelpdeskReplies` does.

## Replies to a help desk request

With phil/helpdesk-bundle and `helpdesk`, `HelpdeskReplies` is a handler ready to use: a route names it.

```yaml
phil_inbound_mail:
    helpdesk:
        requesters: App\Mail\Requesters # a RequesterDirectoryInterface: an address to a participant
    routes:
        - { name: support, address: 'support@example.org', handler: Phil\InboundMailBundle\Infrastructure\Helpdesk\HelpdeskReplies }
```

It leaves to the moderation a held message, a message of an author the directory does not know, and a message without
text. A message whose `Message-ID` the help desk noted, or whose key when it has no `Message-ID` the help desk can
note, is filed already. Otherwise it looks for the request, in order:

1. the thread of a signed reply address, the request's identifier;
2. `In-Reply-To`, then the latest of the `References`, among the `Message-ID`s the help desk noted with `noteMail()`;
3. the subject: the requester's latest request changed within `helpdesk.subject_window` and not closed, whose subject
   is the mail's once their prefixes are taken off. This is a probable match: `RequestFoundBySubject` is dispatched,
   with the key and the request's conversation, for an agent to check.

The reply — or the whole text, when the reply is empty — becomes the requester's answer, and the `Message-ID`, or the key, is noted.
A mail that finds no request opens one in `helpdesk.queue`, under its subject. The help desk checks that the request is
the requester's: a reply that names someone else's request, or a closed one, opens a request of its own.

## Events

`InboundMailScreened` is dispatched for every message processed or found a duplicate, with its key, its outcome, its
route and its reasons: no address and no content. A listener that needs the message reads it from the store by its key.
