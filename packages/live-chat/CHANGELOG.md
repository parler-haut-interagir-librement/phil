# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/live-chat` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Changed

- The development requirements accept `phil/helpdesk-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.

## 0.1.3-alpha - 2026-12-29

### Security

- Refuses `phil/helpdesk-bundle` before 0.5.0-alpha, its latest security release, when installed; earlier versions are
  no longer accepted.
- Requires `phil/conversation-bundle` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-26

### Changed

- `phil/conversation-bundle` 0.3 asks for the blocks between members: install `phil/user-blocks-bundle`, or name your own
  service. See [its configuration](https://github.com/parler-haut-interagir-librement/conversation-bundle/blob/main/doc/configuration.md#user_blocks).
- The development requirements name `phil/user-blocks` 0.1.

### Fixed

- A message in a chat whose request was closed on the help desk's side was kept, for no one to read.
  `visitorSay()` and `agentSay()` throw `ChatNotOpen` when the conversation takes no more messages, and the visitor's
  answer brings an open request back to its agents.

### Security

- Refuses `phil/helpdesk-bundle` before 0.4.0-alpha, its latest security release, when installed; earlier versions are
  no longer accepted.
- Requires `phil/conversation-bundle` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/helpdesk-bundle` 0.3, the minor version released with it, and no earlier one.

### Fixed

- An idle chat is closed after the time set around a change of time, when the clock runs in a timezone that has one: it
  was an hour off.

### Security

- Requires `phil/conversation-bundle` 0.2.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-18

### Added

- `HelpdeskHandoff`, the offline hand-off to `phil/helpdesk-bundle`: the conversation of a chat opened while nobody
  answers becomes a request of the queue it names, through `Helpdesk::adopt()`, nothing copied. The help desk is
  suggested, and required in development.
- `LiveChat`, the service, on the `Conversations` of `phil/conversation-bundle`: `start()`, `isAvailable()`,
  `visitorChat()`, `visitorSay()`, `visitorThread()`, `visitorClose()`, `transcript()`, `sendTranscript()`, `queue()`,
  `chat()`, `activeOf()`, `take()`, `agentSay()`, `transfer()`, `close()`, `closeIdle()` and `purge()`.
- A visitor without an account, named `visitor-` and a ULID, back in with a token of 64 hexadecimal characters kept
  as a SHA-256 hash and compared in constant time; a wrong token reads as no chat. `VisitorPass` hides the token from
  dumps.
- `Chat` and `ChatStatus`: waiting, offline, active, closed; every change one version more, kept by the store only over
  the version it was made from, tried again three times, then `Exception\ChatChanged`.
- Agents: the agent who takes a chat joins its conversation and alone writes in it, transfers it — the other joins,
  the first leaves — or closes it, leaving the conversation; an identifier starting with `visitor-` is refused.
- `LiveChatLimits`: 100 chats in the queue, 5 per agent, 3 transcripts per chat, 30 minutes before an open chat closes,
  30 days before a closed chat is removed, 500 messages per transcript.
- `Contract\AvailabilityInterface` and `AlwaysAvailable`; `Contract\OfflineHandoffInterface` and `KeepInQueue`.
- `Transcript`, `TranscriptLine` and `Speaker`, the agents never named; `PlainTextTranscript`, each message indented and
  its control characters taken out; `Contract\TranscriptMailerInterface`, the address checked and never kept.
- `VisitorName`, the name cleaned and bounded to 80 characters.
- `Contract\LiveChatStoreInterface` and `InMemoryLiveChatStore`.
- The events `ChatRequested`, `ChatTaken`, `ChatTransferred`, `ChatClosed` and `TranscriptSent`, with identifiers only.
- The exceptions `ChatNotFound`, `ChatNotOpen`, `ChatAlreadyTaken`, `NotAssigned`, `AgentAtCapacity`, `QueueFull`,
  `TranscriptLimitReached`, `InvalidVisitor`, `InvalidAgent`, `ChatChanged` and `InvalidLimit`, under
  `Exception\LiveChatExceptionInterface`.
- The fuzz targets `live-chat-visitor-name` and `live-chat-transcript`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- Requires `phil/conversation-bundle` 0.2, the minor version published on 2026-12-16, and no earlier one.
