# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the chats elsewhere | Implement `Contract\LiveChatStoreInterface` and pass it to `LiveChat`. |
| Say when an agent may answer | Implement `Contract\AvailabilityInterface` and pass it as `$availability`. |
| Hand an offline chat to the help desk | Pass a `HelpdeskHandoff` as `$offline`, with `phil/helpdesk-bundle`; or implement `Contract\OfflineHandoffInterface`. |
| Send the transcript by email | Implement `Contract\TranscriptMailerInterface` and pass it as `$mailer`. |
| Tell the agents a visitor waits, update the staff page | Listen to `Event\ChatRequested`, `Event\ChatTaken`, `Event\ChatTransferred` and `Event\ChatClosed` on the PSR-14 dispatcher. |
| Count the transcripts sent | Listen to `Event\TranscriptSent`. |
| Change the bounds | Pass a `LiveChatLimits` as `$limits`. |
| Write the transcript otherwise | Read the `Transcript` and its lines, or give `PlainTextTranscript` a time zone and labels. |
| Freeze time | Pass a PSR-20 clock. |

## Implementing the store

- Key the chats by identifier; keep the status, the agent, the moments, the count of transcripts and the version.
- `update()` replaces the chat only when the kept version is the one given, in one statement —
  `UPDATE … WHERE id = ? AND version = ?` — and says whether a row changed.
- Index the status and the start, for `queue()` and `queueLength()`; the agent and the status, for `activeOf()`; the
  status and the last activity, for `idleSince()`; the closing moment, for `purgeClosedBefore()`.
- Order by moment, then by identifier, so that two chats of the same moment come in a stable order.
- `purgeClosedBefore()` deletes the chats it gives back, and nothing else.
- The library checks every identifier, bound and right before it calls the store: the store keeps what it is given.
