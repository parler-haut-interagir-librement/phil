# Chats

A chat is a conversation of `phil/conversation-bundle`, opened by a visitor alone with `startOpen()`, and the record the
library keeps beside it. The chat's identifier is the conversation's, a UUID.

## What a chat holds

| Field | What it is |
|---|---|
| `id` | The identifier of the conversation, and of the chat. |
| `visitor` | The participant the visitor is: `visitor-` and a ULID, made for this chat. |
| `tokenHash` | The SHA-256 hash of the visitor's token; the token itself is never kept. |
| `visitorName` | The name the visitor gave, cleaned, or null. |
| `status` | `waiting`, `offline`, `active` or `closed`. |
| `agent` | The agent who holds the chat, or who held it last; null until one takes it. |
| `startedAt`, `lastActivityAt`, `closedAt` | When it opened, when someone last wrote in it or took it, when it closed. |
| `transcriptsSent` | How many times the transcript went by email. |
| `version` | One more on each change; a store keeps a change only over the version it was made from. |

The messages are not in the chat: they are in the conversation, sealed at rest, and read through `visitorThread()` or
the bundle's `ConversationReader`.

## Statuses

| Status | Reached by | Then |
|---|---|---|
| `waiting` | `start()` while an agent may answer | In the queue; the visitor writes; an agent takes it. |
| `offline` | `start()` while nobody answers | Handed off once, in the queue; the visitor writes; an agent takes it. |
| `active` | `take()` or `transfer()` | Its agent and the visitor write; its agent transfers or closes it. |
| `closed` | `visitorClose()`, `close()` or `closeIdle()` | Nobody writes; the visitor reads it and asks for the transcript, until `purge()` removes it. |

## The visitor and the token

`start()` gives a `VisitorPass`: the chat's identifier, the visitor's participant, and a token of 64 hexadecimal
characters from `random_bytes()`. The application keeps the pass in the visitor's session, or in a cookie of its own
marked `HttpOnly`, `Secure` and `SameSite=Lax`, never in an address. Every visitor call takes the chat's identifier and
the token: a wrong token reads the same as no chat, `ChatNotFound`, compared in constant time. A dump of the pass shows
`***` for the token.

The name is optional and only shown to the agents: its control and formatting characters are taken out, its white space
made single spaces and trimmed; once cleaned it holds 80 characters at most, else `InvalidVisitor`. A name left empty is
no name. The visitor is never asked for an email address to chat.

## The agents

Who is an agent is the application's to decide: the staff methods — `queue()`, `chat()`, `activeOf()`, `take()`,
`agentSay()`, `transfer()`, `close()` — take the agent's identifier and check nothing else. An agent is named by the
stable identifier the application gives its members, as the bundle names participants; an identifier that starts with
`visitor-` is refused with `InvalidAgent`.

- `take()` takes a waiting or offline chat and joins its conversation. A chat another agent took first throws
  `ChatAlreadyTaken`; taking a chat one holds already does nothing.
- Only the agent who holds a chat writes in it, transfers it or closes it, else `NotAssigned`; before anyone takes it,
  `ChatNotOpen`.
- `transfer()` gives the chat to another agent, who joins the conversation as the first leaves it.
- `close()` and every other way of closing make the agent leave the conversation; the visitor stays in it, to read it.

## Limits

| Limit | `LiveChatLimits` | Default | When reached |
|---|---|---|---|
| Chats in the queue | `queueSize` | 100 | `start()` throws `QueueFull`. |
| Chats one agent answers at once | `agentChats` | 5 | `take()` and `transfer()` throw `AgentAtCapacity`. |
| Transcripts sent per chat | `transcripts` | 3 | `sendTranscript()` throws `TranscriptLimitReached`. |
| Seconds without a message before an open chat closes | `idleSeconds` | 1 800 | `closeIdle()` closes it. |
| Days a closed chat is kept | `retentionDays` | 30 | `purge()` removes it. |
| Messages in a transcript | `transcriptMessages` | 500 | The earliest are left out, and the transcript says so. |

A limit below 1 throws `InvalidLimit`. The queue is counted before the chat is kept: two visitors at once may pass it by
one. The bundle bounds each message, 10 000 characters by default. How often a visitor may open a chat or write is the
application's: a rate limiter on the widget's routes, by address.

## Concurrent changes

Each change reads the chat, changes it, and asks the store to keep it over the version it read. When another request
changed it in the meantime, the change reads it again and checks again, three times at most, then throws
`ChatChanged`, which is safe to try again. Two agents who take the same chat at once: one takes it, the other gets
`ChatAlreadyTaken`.

## The transcript

`transcript()` gives the visitor's chat as a `Transcript`: its lines in the order they were sent, each with its
speaker — `visitor`, `staff`, never the agent's name, or `erased` when the author was erased — its moment and its text.
`PlainTextTranscript` writes it as plain text for an email, in the time zone and with the labels the application gives,
each message indented and its control characters taken out, so that no message passes for another.

`sendTranscript()` checks the address — a valid one of 254 characters at most —, counts the sending, then gives the
address and the transcript to the mailer. The address is not kept and is not in the event `TranscriptSent`. Without a
mailer, every address is refused.
