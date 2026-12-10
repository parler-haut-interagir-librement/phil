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

Implement `Contract\OfflineHandoffInterface` to hand an offline chat on. The chat runs in a conversation of the bundle,
as a request of `phil/helpdesk-bundle` does, so that a help desk can take the conversation as it is, nothing copied.
The help desk does not yet open a request on a conversation that exists: until it does, the hand-off tells the staff —
a notification, a message to a shared inbox — with the chat's identifier. The chat stays in the queue whatever the
hand-off does; the first agent who comes takes it and closes it once answered.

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
`phil/privacy-bundle` or a job of the application's, so that their messages go with them. The events carry identifiers
only.
