# Building on the bundle

A package built on the conversations — a help desk whose requests are conversations, `phil/live-chat` with visitors —
uses four things the bundle gives it, and decides access itself.

## Open conversations

`startOpen()` starts a group conversation with its author alone: a request to a help desk, a chat with a visitor. No
reception setting applies, since nobody else is in it yet.

```php
$request = $conversations->startOpen(ParticipantId::fromString('visitor-31'), 'Where is my order?', 'Ordered on Monday.');
```

A package that must note the conversation before it exists draws the identifier with `ConversationId::generate()` and
gives it as the fourth argument.

## Joining

`join()` brings a participant into a group conversation, or back into it. Called without `$by`, it is the package's
own decision — an agent taking a request — and no reception setting applies; called with an active participant as
`$by`, the newcomer's settings apply, as when a member adds a friend to a group.

```php
$conversations->join($request->id, ParticipantId::fromString('agent-4'));
$conversations->reply($request->id, ParticipantId::fromString('agent-4'), 'It left the warehouse this morning.');
```

Once in, the agent is a participant like any other: they write, read, mute and leave, and receive the notifications and
Mercure updates of the conversation.

## Reading without being in it

`ConversationReader`, which `Conversations` implements, reads a conversation, its messages by page and its participants
without checking that the reader takes part in it: an agent who reads the requests of their queue before taking one. The
package checks access before it calls it.

```php
use Phil\ConversationBundle\Application\Contract\ConversationReader;

$conversation = $reader->conversation($id);
$messages = $reader->messages($id, 20);
$participants = $reader->participants($id);
```

## Following the messages

`MessageSent` and `ConversationStarted` tell a package what happened, by identifiers: a help desk moves a request back
to its agents when the requester answers, a live chat tells the staff that a visitor wrote.

## Closing a conversation

A participant also writes from the pages of the bundle, which know nothing of a request that is closed. A `WritingGuard`
is asked before each message kept in a conversation that exists, whoever calls `Conversations`, and refuses it with
`WritingRefused::closed()`: nothing is written, and the page says so with the status 422.

```php
use Phil\ConversationBundle\Application\Contract\WritingGuard;
use Phil\ConversationBundle\Domain\Exception\WritingRefused;

final readonly class ClosedOrders implements WritingGuard
{
    public function __construct(private Orders $orders) {}

    public function check(ConversationId $id, ParticipantId $author): void
    {
        if ($this->orders->isClosed($id->value)) {
            throw WritingRefused::closed();
        }
    }
}
```

An autoconfigured service that implements it is asked; a bundle tags its own `phil_conversation.writing_guard`. A guard
that needs `Conversations` itself would close a loop between the two: it reads its own store.
