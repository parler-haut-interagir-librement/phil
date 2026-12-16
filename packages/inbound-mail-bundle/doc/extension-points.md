# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## Written by the application

| Interface | What it does | Named by |
|---|---|---|
| `Application\Contract\InboundMailHandlerInterface` | Creates the content of a message: a ticket, a comment, a reply in a thread, held or not | `routes[].handler` |
| `Domain\Contract\SenderDirectoryInterface` | Says whether an authenticated author is known, for the route the message took | `sender_directory` |
| `Infrastructure\Helpdesk\RequesterDirectoryInterface` | Gives the participant of an author's address, for `HelpdeskReplies` | `helpdesk.requesters` |

## Replaced by the application

| Interface | Default | Replace it to |
|---|---|---|
| `Domain\Contract\RawMessageStoreInterface` | `FilesystemRawMessageStore` | Keep raw messages in a database or an object store: `store.type: service` and `store.service` |
| `Application\Contract\RawMessageSealerInterface` | `KeyManagementSealer` | Seal the files of the filesystem store another way: alias the interface |
| `Phil\UploadScan\Contract\Scanner` | none | Scan attachments: `scanner` names the service, such as the one of phil/upload-scan-bundle |
| `Application\Contract\MailboxInterface` | `ImapMailbox` | Read another kind of mailbox for `phil:inbound-mail:fetch`: alias the interface |

A store keeps one message per key — `add()` answers false when a message of the key is there — and removes the
messages received before a moment in `incinerate()`. It notes a message processed in `markProcessed()`, answers
`isProcessed()`, and lists in `unprocessed()` the messages received before a moment and never processed; the tests of
the two stores of the bundle show the contract.

## Another input

An input reads a raw message and its envelope recipients, then calls `InboundMailReceiver::receive()`, or `keep()`
when it answers its sender at once and leaves `process($key)` to a worker. A parser of a provider's own webhook is a
request parser of Symfony's Webhook component that does the same.

## Events

| Event | When |
|---|---|
| `Domain\Event\InboundMailScreened` | A message was processed or found a duplicate: its key, outcome, route and reasons |
| `Infrastructure\Helpdesk\RequestFoundBySubject` | `HelpdeskReplies` filed a reply by its subject alone: its key and the request's conversation, for an agent to check |

## Relied on

- `InboundMailReceiver` keeps no state between calls: one instance serves every request and every worker.
- A rejected message never reaches a handler; a held one always says why.
- The events and the remote events carry no address and no content.
