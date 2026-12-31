# Requests

## A request is a conversation

`Helpdesk` is the entry point. A request opens a conversation of phil/conversation-bundle with its requester alone,
through `Conversations::startOpen()`, and keeps beside it a queue, a status and an assignee:

```php
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Domain\ValueObject\QueueName;

$ticket = $helpdesk->open(ParticipantId::fromString('member-7'), QueueName::fromString('billing'), 'Wrong invoice', 'I was charged twice.');
```

The request is named by its conversation's identifier, `$ticket->conversation`. Its subject and messages are those of
the conversation: sealed at rest, read and unread, notified to its participants. An undeclared queue throws
`InvalidQueue`; a subject or a body the conversations refuse throws their `InvalidConversation`.

## A conversation started elsewhere

`adopt()` takes a conversation that already exists as a request, without copying its messages: a live chat of
phil/live-chat left while nobody answered, say, whose `HelpdeskHandoff` calls it. The requester must be an active
participant of the conversation, or the call throws `NotAParticipant` of the conversations; a conversation that is a
request already stays as it is, in its queue.

```php
$ticket = $helpdesk->adopt($conversationId, ParticipantId::fromString('visitor-01JE…'), QueueName::fromString('support'));
```

The request is new, assigned to nobody, and `TicketOpened` is dispatched as for `open()`. The agents of its queue answer
in the conversation, where its participants already read.

## Replies by email

The help desk notes which request each email belongs to, by its `Message-ID`, so that a reply finds its request through
`In-Reply-To` or `References` (RFC 5322, section 3.6.4) even when its subject is that of another:

```php
$helpdesk->noteMail($id, $messageId);               // a mail about the request
$helpdesk->ofMail($inReplyTo, $references);         // the request a mail replies to, or null
$helpdesk->answerByMail($requester, $reply, $messageId, $inReplyTo, $references);
$helpdesk->answerMail($id, $requester, $reply, $messageId); // a request the application found by itself
$helpdesk->openByMail($requester, QueueName::fromString('support'), $subject, $body, $messageId);
```

A mail sent about a request takes an identifier the application writes, noted before the mail leaves, so that a reply
finds its request even when the worker stops between the two:

```php
// One identifier for each mail, the same when it is sent again: the request and the message it tells about.
$messageId = \sprintf('%s.%d@desk.example.org', $id->value, $message->sequence());

$helpdesk->noteMail($id, $messageId);
$email->getHeaders()->addIdHeader('Message-ID', $messageId);
$mailer->send($email);
```

A mail sent again after a failure keeps its identifier and its request; the requester may still receive it twice. Some
providers write an identifier of their own over it: note that one too, `SentMessage::getMessageId()`, in a listener of
the `SentMessageEvent` of Symfony Mailer.

`ofMail()` looks up `In-Reply-To`, then the latest hundred `References` from the latest; identifiers are compared
without angle brackets and in lowercase, and one no server could have written is passed over. A mail noted already keeps
its first request: a forged identifier never moves a thread. `answerByMail()` adds the reply as the requester's answer —
the request must be theirs and not closed, as on its page —; it gives back null when the mail replies to no request, for
the application to open one with `openByMail()`. phil/inbound-mail-bundle gives a handler these headers already read.

These three methods note the mail's own `Message-ID` and do their work in one transaction, both or neither: a mail
handed twice, even to two workers at once, is answered or opens a request once, and a mail handed again after a failure
is not lost. The listeners of `MessageSent`, of `TicketOpened` and of the workflow then run inside that transaction: a
mail one of them sends right away is not called back when the transaction is, so send it through Messenger. A mail
without a readable identifier is answered each time it comes.

The notes live as long as their request, and go when its requester's data is erased: a late reply then opens a new
request.

## The requester

```php
$helpdesk->requests($requester);                    // their requests, latest change first, by pages of 50
$helpdesk->ofRequester($id, $requester);            // one of them; someone else's is not found
$helpdesk->answer($id, $requester, 'Any news?');
$helpdesk->withdraw($id, $requester);               // closes it
```

A requester who left the conversation still reads their request, and answering brings them back into it.

What the requester writes in the conversation itself, on the pages of phil/conversation-bundle or in a live chat,
counts as an answer: the request comes back to the agents. A message of anyone else there only notes that the request
changed.

## The agents

An agent works the queues `QueueAccess` grants the person signed in:

```php
$helpdesk->queues();                                // the queues they work
$helpdesk->desk();                                  // the requests of those queues, latest change first
$helpdesk->desk(QueueName::fromString('billing'), Status::Waiting, $agent, page: 2);
$ticket = $helpdesk->forAgent($id);                 // a request of another queue is not found

$helpdesk->reply($id, $agent, 'We are on it.');     // joins the conversation, assigns it to them if it was to nobody
$helpdesk->replyWith($id, $agent, 'thanks', 'fr');  // a canned reply, written for the request
$helpdesk->assign($id, $colleague, $agent);         // the colleague joins the conversation; null unassigns
$helpdesk->move($id, QueueName::fromString('tech'), $agent); // to another queue they work, assigned to nobody
$helpdesk->apply($id, 'resolve');                   // take, resolve, reopen or close
$helpdesk->transitions($ticket);                    // those they may apply now
```

An agent who answers or is assigned joins the conversation: they receive its next messages, and the requester sees
them as a participant. A request of a queue the agent does not work throws `TicketNotFound`, as one that does not exist.

The agents the help desk brought into the conversation leave it, and read it no more, when the request leaves them:

- moved to another queue, it loses its assignee and all of them leave;
- assigned to someone else, or to nobody, the assignee it had leaves.

Someone who took part in the conversation before it became a request stays, as the requester does. The help desk does
not see a role withdrawn: the application says it.

```php
$helpdesk->releaseAgent($agent, [QueueName::fromString('billing')]); // the queues they work no more, or every queue without them
```

## Two people at once

Each change is made on the request as it is kept at that moment, under a lock: a request withdrawn while an agent
answers stays closed, one moved stays in its new queue, and a requester erased stays erased. An agent who assigns, moves
or changes a request that left their queues meanwhile is told it does not exist.

## The workflow

The status moves through the Symfony Workflow state machine `phil_helpdesk_ticket`:

| Transition | From | To | Applied |
|---|---|---|---|
| `take` | new | open | when the request is assigned, or by an agent |
| `wait` | new, open | waiting | when an agent answers |
| `answer` | waiting, resolved | open | when the requester answers |
| `resolve` | new, open, waiting | resolved | by an agent |
| `reopen` | resolved | open | by an agent |
| `close` | new, open, waiting, resolved | closed | by an agent, or the requester |

A closed request takes no more messages: an answer or a reply throws `TransitionRefused`, as a transition the workflow
does not allow from where the request stands. Its conversation is closed too: a message written there without the help
desk throws the `WritingRefused` of phil/conversation-bundle. The workflow dispatches the events of the component
through the application's event dispatcher, so a guard holds a transition and a listener follows it:

```php
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;

#[AsEventListener('workflow.phil_helpdesk_ticket.guard.close')]
final class CloseAfterTheSurvey
{
    public function __invoke(GuardEvent $event): void
    {
        // $event->getSubject() is the Ticket; $event->setBlocked(true, 'Ask the survey first.') holds the transition.
    }
}
```

The guards and the listeners run while the request is locked, inside the transaction that changes it: keep them short,
and leave slow work to Messenger. A listener that fails undoes the change.

`workflow.announce` is not dispatched unless `workflow_announce` is true
([Configuration](configuration.md#workflow_announce)): after each transition, it would ask every guard of the
transitions then enabled.

## Events

`TicketOpened` follows each request opened, `TicketAssigned` each assignment, and each move that takes the request from
its assignee when `move()` is told who moves it, both by identifiers only; the messages
of a request are the `MessageSent` of phil/conversation-bundle, and its changes of status the events of the workflow.

## The link to a request in a mail

`TicketLinks::for($ticket, $recipient)`, or `phil_helpdesk_link(ticket, recipient)` in a Twig template, writes the
absolute link to a request for the person a mail goes to: the requester's page for its requester, the agents' page for
anyone else. A mail read on another device opens the same request where its reader may see it. Outside a request, in a
worker, the router builds the link on `framework.router.default_uri`.

## The pages

The requesters' routes, from `config/routes.php`:

| Route | Path | What it shows |
|---|---|---|
| `phil_helpdesk_requests` | `/` | The requester's requests and their status |
| `phil_helpdesk_new` | `/new` | The form that opens a request: queue, subject, question |
| `phil_helpdesk_request` | `/{id}` | A request: its queue, status and conversation, the forms that mark it read, answer and close it |
| `phil_helpdesk_read` | `/{id}/read` | Posted by the form that marks the conversation read, up to the last message shown |
| `phil_helpdesk_answer`, `phil_helpdesk_withdraw` | `/{id}/answer`, `/{id}/withdraw` | Posted by those forms |

The agents' routes, from `config/routes_agents.php`, and grafted on the dashboards of EasyAdmin:

| Route | Path | What it shows |
|---|---|---|
| `phil_helpdesk_desk` | `/` | The desk: the requests of the agent's queues, filtered by queue, status and "assigned to me" |
| `phil_helpdesk_ticket` | `/{id}` | A request: its requester, queue, status, assignee and conversation, the forms that answer, assign, apply a transition and move it |
| `phil_helpdesk_canned_reply` | `/{id}/canned-reply?reply=` | A canned reply as written for the request, and the form that sends it |
| `phil_helpdesk_reply`, `phil_helpdesk_assign`, `phil_helpdesk_transition`, `phil_helpdesk_move` | `/{id}/reply`, `/{id}/assign`, `/{id}/transition/{transition}`, `/{id}/move` | Posted by those forms |

Showing a request changes nothing: the Stimulus controller of phil/conversation-bundle, when the application has the
[assets of that bundle](https://github.com/parler-haut-interagir-librement/conversation-bundle/blob/main/doc/installation.md#the-assets),
posts the form that marks it read as the page opens; without it, the requester presses its button.

Every form is posted with Symfony's stateless CSRF token `phil_helpdesk`; a request a browser says comes from another site
is refused. A refused change is said on the page, with the status 422. The pages are not cached; their labels come in
English and French, in the translation domain `phil_helpdesk`, where the labels of the queues are translated too.
