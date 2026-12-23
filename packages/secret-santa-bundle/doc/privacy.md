# Privacy

Every method of `GiftExchanges` takes the identifier of the person acting, as the application authenticated them, and
gives that person their own part of the exchange and nothing else.

## Who reads what

| Person | Reads | Never reads |
|---|---|---|
| Organizer | The participants, whether the exchange is drawn, who has not given an address yet | Any pair, any address, any question |
| Giver | Their receiver; their receiver's address, by post, from the moment chosen; their own questions and the answers | Who gives to them, anyone else's receiver |
| Receiver | The questions their giver asked them | Who asked them |

The organizer reads the draw only as a participant, when they listed themselves among the participants: they then
learn their own receiver, like everyone else.

## A person's data

`withdrawAddress()` forgets a participant's address: their giver then reads `NotAvailable::noAddress()` until they give
another one.

With [phil/privacy-bundle](https://github.com/parler-haut-interagir-librement/privacy-bundle) installed, the bundle
answers its access and erasure requests, the data subject being the identifier of the participant or the organizer:

- the export gives each exchange the person organizes or takes part in, their address, the questions they asked and
  those asked of them, with the answers; it names nobody else;
- the erasure takes their address, the questions they asked and the answers they gave.

**The identifier stays until the exchange is closed**: in the list of participants, as organizer, and in the sealed
draw, which is one value for everyone. The erasure report says so: `survives` for the exchange, `redacted` for the
participants and the questions. Without phil/privacy-bundle, `partsOf()` and `forget()` do the same.

## The refusals

| Refusal | When |
|---|---|
| `AccessDenied::notOrganizer()` | Someone other than the organizer draws, reads the overview or closes the exchange. |
| `AccessDenied::notParticipant()` | Someone outside the participants — the organizer who does not take part included — reads a receiver, an address or questions, gives an address, asks or answers. |
| `AccessDenied::notYourQuestion()` | A participant answers a question that was not asked of them. An unknown question gets the same refusal, so that nobody learns which questions exist. |
| `NotAvailable::notDrawn()` | A receiver, an address or a question is asked for before the draw. |
| `NotAvailable::alreadyDrawn()` | The exchange is drawn again, or two draws race: only the first is kept. |
| `NotAvailable::inPerson()` | An address is given or read in an exchange in person, which keeps none. |
| `NotAvailable::addressNotYet()` | A giver reads the address before the moment the organizer chose. |
| `NotAvailable::noAddress()` | The receiver has not given an address yet. |
| `NotAvailable::tooManyQuestions()` | A giver has already asked `max_questions_per_giver` questions. |
| `NotAvailable::alreadyAnswered()` | A question is answered again, or two answers race: only the first is kept. |
| `InvalidRequest` | An identifier, a list of participants or a text out of bounds. |
| `ExchangeNotFound` | No exchange has this identifier. |
| `TamperedData` | A sealed value does not open: changed in the store, copied from another row, or sealed under another secret. |

Each implements `SecretSantaRefusal`, to catch them together.

## What the sealing protects

The draw, the addresses, the questions and the answers are sealed with XChaCha20-Poly1305 under a key derived from the
bundle's secret by HKDF. Each sealed value is bound to its place — its exchange, its row, its giver for a question or
an answer, and its kind — so a value copied onto another participant, giver, question or exchange does not open.

The question table names the giver alone: the receiver comes from the sealed draw when the question is read, so no
column holds a pair. Someone who reads the database without the secret learns who takes part, who gave an address and
how many questions each giver asked, never who gives to whom.

The sealing does not protect against someone who holds both the database and the secret: keep the secret out of the
organizer's reach when the organizer administers the server.

## Closing an exchange

`close()` forgets the exchange with its draw, addresses and questions. Run it once the gifts are given, so that no
address stays longer than the exchange needs it.
