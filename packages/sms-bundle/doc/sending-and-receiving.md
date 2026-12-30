# Sending and receiving

## Segments

`Segments::count()` — and `SmsSender::preview()`, which calls it — counts a text as the networks bill it:

| Alphabet | One segment | Each segment of a concatenated text |
|---|---|---|
| GSM-7, when every character belongs to GSM 03.38 | 160 septets | 153 septets |
| UCS-2, otherwise | 70 UTF-16 code units | 67 UTF-16 code units |

A character of the GSM extension table — `€ [ ] { } \ ^ ~ |` and the form feed — takes two septets; a character
outside the basic plane of Unicode, an emoji for instance, takes two code units. Neither is split between two
segments, so a long text may take one segment more than its units divided by 153 or 67.

The result, a `SegmentCount`, names the alphabet, the units, the segments and `ucs2Triggers`: the characters that
moved the text to UCS-2, each once, in order. `isUcs2BecauseOfOneCharacter()` is the warning to show: replacing that
one character halves the cost or better. A text that is not UTF-8, or longer than 10 000 characters, is refused with
`InvalidSms`.

### Parameters

A template is not the text people receive: `{code}` takes eight septets, the code six, and one accented name moves the
whole text to UCS-2. Give `preview()` and `send()` the template and its parameters, each under its whole placeholder:

```php
$template = 'Hello {name}, your code is {code}.';

$sender->preview($template, ['{name}' => 'Zoë', '{code}' => 482913])->segments;
$sender->send($number, $template, ['{name}' => 'Zoë', '{code}' => 482913]);
```

Both replace them the same way, then count: what the preview announces is what leaves. The values are put in as they
are, in one pass, so that a name written `{code}` stays a name; a placeholder without a value stays in the text. Preview
a message to many people with the values of each, since their segments may differ. A text already translated or rendered
needs no parameters.

## Sending

`SmsSender::send(PhoneNumber $to, string $body, array $parameters = [])` sends through the texter, in this order of checks:

1. the text, its parameters in it, is UTF-8, says something, and takes no more than `max_segments` segments (`InvalidSms`);
2. the number belongs to a numbering plan (`NumberRefused::notValid()`);
3. the number is mobile, or fixed line or mobile, unless `require_mobile` is `false` (`NumberRefused::notMobile()`);
4. its owner has not withdrawn their consent (`RecipientOptedOut`).

The text leaves to the number in E.164, its extension left out, from `from` or the transport's own sender. `SmsSent`
then leaves with the number, the segments and the transport's message identifier — never the body.

## Receiving

The application parses its provider's inbound payload — each provider writes its own — into an `InboundSms` and
gives it to `SmsReceiver::receive()`. A body that is not UTF-8, or longer than 2 000 characters, is refused.

A **keyword** is the whole message, in any case, accents and surrounding spaces and `. ! ? ¡ ¿` ignored:

| Keyword | Words |
|---|---|
| `Keyword::Stop` | STOP, STOPALL, STOP ALL, UNSUBSCRIBE, CANCEL, END, QUIT, REVOKE, OPT OUT, OPT-OUT, OPTOUT, ARRÊT, ARRÊT TOUT, FIN, ANNULER, QUITTER, DÉSABONNER |
| `Keyword::Start` | START, UNSTOP, ABONNER |
| `Keyword::Help` | HELP, INFO, AIDE |

These words are at least those the FCC, in the United States, takes for a withdrawal whatever the sender asks for
([47 CFR 64.1200(a)(10)](https://www.ecfr.gov/current/title-47/section-64.1200)), and those the
Canadian Common Short Code policies recommend, in English and French. An accent counts for nothing, whether the phone
sends it with its letter or as a mark after it, and the words of OPT OUT may stand apart by any spaces.

Do not ask people to answer ANNULER or CANCEL to cancel a booking: the word stops every text.

"please stop" is a message, not a keyword: a person who means to stop and writes a sentence is read by the
application, which may withdraw the consent through `Consents::optOut()`.

STOP withdraws the consent at once; START gives it back; HELP changes nothing. Each keyword is answered with its
reply, if one is configured, from the number the text was sent to, or else from `from`: the answer to STOP is the one
text a number that withdrew may still receive. `SmsReceived` then leaves with the text and its keyword, a keyword or
not.

A provider delivers a text again when it got no answer, sometimes after the person has written something else. Give
`InboundSms` the provider's identifier of the text as `id`, and the time it was **sent** as `receivedAt` when the provider
tells it:

- a text whose `id` was already read changes no consent, and a STOP still in force is told to the listeners again;
- a START sent before the last withdrawal, or in the same second, does not give the consent back;
- a STOP withdraws the consent however late it comes.

A STOP or a START that came too late is not answered, since its answer would be wrong. `SmsReceived` leaves all the same:
a listener that acts on a START asks `Consents::isOptedOut()` first. Without `id`, and with the time of delivery as
`receivedAt`, an old START delivered again cannot be told from a new one.

### A START and a STOP at once

After an outage, a provider may deliver a START and a STOP together, to two processes. Both are recorded, and the STOP
prevails unless the START was sent at a later second: `Consents` applies this rule to the history each time it reads the
consent, without a lock. The last record of `history()` may then be a START that gave nothing back: ask `isOptedOut()`,
never the last record. A listener of `RecipientOptedIn` that resumes something asks it too, since a STOP may have
followed.

## Consent

`Consents` keeps the consent of each number, keyed by its E.164 form. A number nobody withdrew is opted in: the
application asks for consent before the first text, as the law asks, and may record it with `optIn()` and
`ConsentSource::Application`.

Every change is recorded, an unchanged one too — a second STOP keeps its own proof — with the instant, the source
(`Keyword`, `ProviderReport`, `Application` or `Erasure`) and the evidence: the message texted, `remote-event:` and the
identifier of the provider's report, or what the application wrote, up to 2 000 characters. `history()` gives them
back, the oldest first.

`RecipientOptedIn` leaves only when the consent changes. `RecipientOptedOut` may come more than once for a number, with
`repeated` set after the first: the withdrawal is recorded before the listeners are called, and a second STOP calls again
one that failed. A listener that sends a message or counts reads `repeated` first.

## Provider reports

For each name in `remote_event_consumers`, the bundle registers a consumer of `symfony/remote-event`. Of the remote
events of the webhook so named, it reads the `SmsEvent`s:

| Event | What the bundle does |
|---|---|
| `SmsEvent::UNSUBSCRIBED` | Withdraws the recipient's consent, with the source `ProviderReport` |
| `SmsEvent::DELIVERED`, `SmsEvent::FAILED`, `SmsEvent::CLICKED` | Dispatches `DeliveryReported` |

The recipient's number is read with `default_region` when the provider writes it without its country code. Any other
event, and a report naming no number of a plan, is left alone rather than refused: the provider would only post it
again.
