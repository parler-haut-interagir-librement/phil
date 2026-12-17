# phil/live-chat

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/live-chat/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/live-chat)

**Live chat between a site's visitors and its staff, on phil/conversation-bundle: a queue, agents who take and pass on
chats, opening hours, and transcripts on request.**

phil/live-chat lets a visitor write to the staff of a site without an account. The visitor opens a **chat** with a
first message and, if they like, a name; the library names them by a participant of their own, `visitor-` and a ULID,
and gives them a **token** that lets them back in, kept only as a hash. The chat waits in the **queue** until an
**agent** takes it; that agent alone writes in it, **transfers** it to another agent or **closes** it. The messages are
those of a conversation of `phil/conversation-bundle`, sealed at rest; the notifications and the Mercure updates of the
bundle follow them.

- Outside the hours an **availability** gives — the opening hours of `phil/opening-hours`, a switch on the staff page —,
  a chat goes to the **offline hand-off**, the help desk of the application, and stays in the queue.
- The queue, the chats one agent answers at once, and the transcripts sent per chat are bounded.
- An open chat nobody writes in for thirty minutes closes; a closed chat is removed after thirty days, and given back so
  that the application erases its visitor from the conversations.
- The visitor may ask for the **transcript** by email, three times per chat at most; the address is used for that
  message and never kept. The transcript names no agent.
- Every change of a chat is kept over the version it was made from: two agents never take the same chat.

It is a plain PHP library on `phil/conversation-bundle`, `psr/clock`, `psr/event-dispatcher` and `symfony/uid`. The
chats live in a store behind one interface, in memory for tests and scripts. It holds no state between calls and runs
in a worker. The widget, the staff pages, the database table and the mailer belong to the application or to a bundle.

## Status

| Part | State |
|---|---|
| A visitor opens a chat without an account, with a name optional, and comes back with a token kept as a hash | Implemented and tested |
| The queue, oldest first and bounded; an agent takes a chat and joins its conversation | Implemented and tested |
| The agent who holds a chat writes in it, transfers it or closes it; a bounded number of chats per agent | Implemented and tested |
| Changes kept over the version they were made from, tried again three times | Implemented and tested |
| Availability and offline hand-off, behind two ports | Implemented and tested |
| The offline hand-off to `phil/helpdesk-bundle`: the chat's conversation adopted as a request, nothing copied | Implemented and tested |
| Idle chats closed, closed chats removed after their retention | Implemented and tested |
| Transcripts, as plain text, sent by email a bounded number of times, the address not kept; with a fuzz target | Implemented and tested |
| The visitor name cleaned and bounded, with a fuzz target | Implemented and tested |
| Events with identifiers only; in-memory store | Implemented and tested |
| A Symfony bundle: Doctrine store, widget loaded on the visitor's request, staff pages, Mercure topics | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the service. |
| [Chats](doc/chats.md) | What a chat holds, its statuses, the visitor and the token, the agents, the limits and the transcript. |
| [Integrating a feature](doc/integrating.md) | The widget, the staff page, opening hours, the help desk, the transcript mail, the scheduled tasks and privacy. |
| [Extension points](doc/extension-points.md) | The ports, events and arguments an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests and fuzz targets, and how to test code that uses the live chat. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/live-chat
```

```php
use Phil\LiveChat\InMemoryLiveChatStore;
use Phil\LiveChat\LiveChat;
use Symfony\Component\Clock\NativeClock;

$chat = new LiveChat($conversations, new InMemoryLiveChatStore(), new NativeClock());

$pass = $chat->start('Is the shop open on Sunday?', 'Ada');   // kept in the visitor's session
$chat->take($pass->chat, 'agent-4');
$chat->agentSay($pass->chat, 'agent-4', 'Yes, from noon to five.');
$chat->visitorThread($pass->chat, $pass->token);              // both messages
$chat->close($pass->chat, 'agent-4');
```

`$conversations` is the `Conversations` service of `phil/conversation-bundle`.

## Requirements

PHP 8.5 or later with `ext-filter`, `ext-mbstring` and `ext-sodium`, and `phil/conversation-bundle`;
`phil/helpdesk-bundle` for the hand-off to the help desk.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
