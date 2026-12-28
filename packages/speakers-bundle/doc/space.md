# The speaker's space

## The personal link

```php
$links->send('spring-2027', $ana->id);           // mails a fresh link, through Messenger
$issued = $links->issue('spring-2027', $ana->id); // or gives it to you, to send yourself
$issued->url->toString();
$links->revoke('spring-2027', $ana->id);          // closes every link of this speaker at this event
```

A link opens the space of one speaker at one event, until `links.lifetime` after the event, or after it is issued when
the event is over. The tables keep its token only as a keyed hash: a link lost is replaced by another, never read again.
Links sent before keep opening until they are revoked. Past sixteen links, or once the event is put off beyond their
expiry, the next link starts a new series and the ones before close.

The mail holds the link in clear. When the Mailer sends through Messenger, as it does by default where both are there,
the mail waits in the transport of `SendEmailMessage`, and in the one of the failed messages: keep both private. The
message of this bundle, `SendSpeakerLink`, holds no link: it is issued when the mail is written.

### A lost link

On the page `phil_speakers_link`, a speaker gives their address and gets a fresh link for each event whose link still
opens. A link you never sent, revoked, or let expire stays yours to give: the page never opens a space again.

The answer is the same whether the address is a speaker's or not, and the limits count both alike. Send
`SendRequestedLinks` to an asynchronous transport, or the time the page takes to answer may tell them apart: see
[The asynchronous transport](#the-asynchronous-transport).

Each request uses one of the sixteen links of the series: whoever knows the address of a speaker may, over several days,
close their older links, each time with a new one in the speaker's mailbox.

Whoever has the link can act for the speaker. That is why the space never shows or changes the address of the speaker,
which only `Speakers::contact()` does. The page goes with `Referrer-Policy: no-referrer` and `no-store`. Keep the query
string of this page out of your access logs.

## What changes, and until when

| Part | Until |
|---|---|
| Profile, biography for the event, public page | The link closes |
| Title and description of a talk, availability | `editableUntil` of the event |
| Slides, messages to the attendees | The link closes |

A talk has a revision: a form opened before someone else changed the talk is refused, and what was typed stays in it,
beside the talk as it is now. A speaker reaches only the talks they give at the event of the link; any other is not
found.

## Slides

Slides are a web address or a file: PDF, PowerPoint (`.pptx`) or OpenDocument (`.odp`). The type is read from the
content, not from the name, and a presentation with macros is refused. A file is for the speakers of the talk, or for
everyone once the talk is published; it is always sent as a download, never displayed by your site.

The files go to `slides.directory`, which the web server must not serve. To scan them with `phil/upload-scan`:

```php
// config/services.php
$services->set(Phil\SpeakersBundle\Infrastructure\Scan\UploadScanInspector::class)
    ->args([service(Phil\UploadScan\Contract\Scanner::class), service(Phil\UploadScan\ScanPolicy::class)]);
```

```yaml
# config/packages/phil_speakers.yaml
phil_speakers:
    slides:
        inspector: Phil\SpeakersBundle\Infrastructure\Scan\UploadScanInspector
```

## The attendees

With an `AttendeeDirectory`, the space shows how many people registered to each talk and the names of the first 500,
never their addresses. The speaker writes to them, `messages.per_talk` times at most. Each attendee gets their own mail,
once, that names the speaker and the talk; one whose address the directory leaves out gets none.

A message counts as soon as one mail may have left, even when others fail: only one that the queue did not take is given
back. A mail that fails does not hold the others back, and Messenger tries it again without writing again to those
already served.

### The asynchronous transport

Route every message of the bundle to an asynchronous transport:

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            async: '%env(MESSENGER_TRANSPORT_DSN)%'
        routing:
            'Phil\SpeakersBundle\Application\Message\*': async
```

Then run `php bin/console messenger:consume async`. Without this routing, the mails leave while the speaker waits, a
mail that fails shows them an error although the others got theirs, and nothing is tried again. Keep these messages off
a bus with the `doctrine_transaction` middleware: a failure there would take back the record of whom was served.

### Old messages

Remove old messages, and the record of whom each went to, from a scheduled task:

```php
$messages->purge(new DateTimeImmutable('-1 year')); // AttendeeMessages
```
