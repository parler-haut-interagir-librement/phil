# Integrating a feature

## The widget

The widget is the application's. Load it on the visitor's request — a button that loads the script and opens the
form — rather than on every page, and without any third-party tracker: the library does not follow what the visitor
reads, and keeps no list of the visitors on the site.

- Show the offline form when `isAvailable()` is false: the message still opens a chat, handed off.
- On `start()`, keep the `VisitorPass` in the session and give the page the chat's identifier only.
- Read the messages with `visitorThread()`; with the bundle's Mercure updates, the page loads the new ones as they come,
  since the visitor is a participant of the conversation.
- Put a rate limiter on the routes that call `start()` and `visitorSay()`, by address.

```php
$pass = $chat->start($request->getPayload()->getString('message'), $request->getPayload()->getString('name'));
$session->set('live_chat', [$pass->chat, $pass->token]);
```

## The staff page

The staff page lists `queue()`, the chats of the agent with `activeOf()`, and each chat with the bundle's
`ConversationReader`, which reads without checking that the reader takes part. The application checks that the person
is an agent before any of these calls. Listen to `ChatRequested` to tell the agents a visitor is waiting, and to
`ChatTaken` to take the chat off the others' queue.

## Opening hours

Implement `Contract\AvailabilityInterface` on the opening hours of `phil/opening-hours`, and add a switch if the staff
may close the chat by hand:

```php
final readonly class StaffHours implements AvailabilityInterface
{
    public function __construct(private OpeningHours $hours, private StaffSwitch $switch) {}

    public function isAvailableAt(DateTimeImmutable $moment): bool
    {
        return $this->switch->isOn() && $this->hours->isOpenAt($moment);
    }
}
```

## The help desk

With `phil/helpdesk-bundle` installed, `HelpdeskHandoff` hands an offline chat to the help desk: its conversation
becomes a request of the queue it names, through `Helpdesk::adopt()`, nothing copied. The agents of that queue answer
from their desk, and the visitor reads the answer in the chat; the request's requester is the chat's visitor.

```php
use Phil\LiveChat\HelpdeskHandoff;

$chat = new LiveChat($conversations, $store, $clock, $openingHours, new HelpdeskHandoff($helpdesk, 'support'));
```

The chat stays in the queue whatever the hand-off does: an agent who comes before the help desk answers takes it as
usual. The chat and the request are two views of one conversation. What the visitor answers in the chat brings the
request back to the agents of the help desk; once the request is closed, the chat takes no more messages either and
throws `ChatNotOpen`, while a chat closed leaves the request open. Without the help desk, implement
`Contract\OfflineHandoffInterface` to tell the staff — a notification, a message to a shared inbox — with the chat's
identifier.

## The transcript mail

Implement `Contract\TranscriptMailerInterface` with Symfony Mailer and `PlainTextTranscript`:

```php
final readonly class TranscriptMailer implements TranscriptMailerInterface
{
    public function __construct(private MailerInterface $mailer) {}

    public function send(#[\SensitiveParameter] string $address, Transcript $transcript): void
    {
        $this->mailer->send(new Email()
            ->to($address)
            ->subject('Your chat with us')
            ->text(new PlainTextTranscript(new DateTimeZone('America/Toronto'))->render($transcript)));
    }
}
```

Log nothing of the address. The library counts the sending before it calls the mailer: a mail that fails still counts.

## Scheduled tasks

Call `closeIdle()` every few minutes and `purge()` once a day, from Symfony Scheduler or a cron job. Each call handles
five hundred chats at most; call it again while it gives back a full batch.

## Privacy

A chat holds no address and no account: a participant made for it, a name if the visitor gave one, and the hash of a
token. `purge()` gives back the chats it removed: erase each `visitor` from the conversations, through
`phil/privacy-bundle` or a job of the application's, so that their messages go with them; a chat handed to the help desk
is also a request, whose requester the help desk's erasure wipes. The events carry identifiers only.
