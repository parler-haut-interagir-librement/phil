# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `LiveChat` | The service: `start()`, `isAvailable()`, `visitorChat()`, `visitorSay()`, `visitorThread()`, `visitorClose()`, `transcript()`, `sendTranscript()`, `queue()`, `chat()`, `activeOf()`, `take()`, `agentSay()`, `transfer()`, `close()`, `closeIdle()` and `purge()`. |
| `Chat` | A chat kept: its conversation, visitor, token hash, name, status, agent, moments, transcripts sent and version. |
| `ChatStatus` | `Waiting`, `Offline`, `Active` or `Closed`; `isQueued()`. |
| `VisitorPass` | What `start()` gives the visitor: the chat, the visitor's participant and the token, hidden from dumps. |
| `VisitorName` | `normalize()`, the cleaning and the bound of a visitor's name. |
| `LiveChatLimits` | The queue, the chats per agent, the transcripts per chat, the idle time, the retention and the transcript length. |
| `Transcript`, `TranscriptLine`, `Speaker` | The messages of a chat, by speaker: visitor, staff or erased. |
| `PlainTextTranscript` | A transcript as plain text, in a time zone and with the application's labels. |
| `AlwaysAvailable` | The default availability: always. |
| `KeepInQueue` | The default offline hand-off: the chat only waits in the queue. |
| `HelpdeskHandoff` | The offline hand-off to `phil/helpdesk-bundle`: the chat's conversation becomes a request of a queue. |
| `InMemoryLiveChatStore` | The chats in memory, for tests and scripts. |
| `Contract\LiveChatStoreInterface` | Where the chats are kept, each change over the version it was made from. |
| `Contract\AvailabilityInterface` | Whether an agent may answer at a moment. |
| `Contract\OfflineHandoffInterface` | What becomes of a chat opened while nobody answers. |
| `Contract\TranscriptMailerInterface` | Sends a transcript to the address the visitor gave. |
| `Event\ChatRequested`, `Event\ChatTaken`, `Event\ChatTransferred`, `Event\ChatClosed`, `Event\TranscriptSent` | What happened to a chat, by identifiers. |
| `Exception\LiveChatExceptionInterface` | Every exception of the package. |
| `Exception\ChatNotFound` | No chat, or a token that does not open it. |
| `Exception\ChatNotOpen` | A closed chat, or one no agent took yet. |
| `Exception\ChatAlreadyTaken` | Another agent took the chat first. |
| `Exception\NotAssigned` | Another agent holds the chat. |
| `Exception\AgentAtCapacity` | The agent answers as many chats as the limits allow. |
| `Exception\QueueFull` | The queue holds as many chats as the limits allow. |
| `Exception\TranscriptLimitReached` | The transcript was sent as many times as the limits allow. |
| `Exception\InvalidVisitor` | A name too long, or an address refused. |
| `Exception\InvalidAgent` | An agent named like a visitor, or a transfer to the same agent. |
| `Exception\ChatChanged` | The chat changed under every attempt; safe to try again. |
| `Exception\InvalidLimit` | A limit below 1. |
