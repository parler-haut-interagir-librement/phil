# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a network or a server: the conversations of the bundle run
on SQLite in memory, their texts kept plain. It covers a chat opened, online and offline, the queue and its bound, the
token and the name, an agent who takes, writes, transfers and closes, the checks of each, the agents' capacity, the
races on a chat and the attempts tried again, the idle chats and the purge, the transcript, its speakers, its length
and its sending, the defaults, the limits and the in-memory store. In the monorepo, Infection holds the package at
100 % of covered mutants.

The fuzz target `live-chat-visitor-name`, under `tests/Fuzz`, gives the visitor name any bytes: a name is cleaned or
refused with `InvalidVisitor`, and a name kept is valid UTF-8 on one line, without control characters nor white space
around it, within its length, and stays the same when cleaned again. The fuzz target `live-chat-transcript` gives the
plain-text transcript any message: the text is valid UTF-8 without control characters but line breaks, and every line
of a message is indented.

## Testing code that uses the live chat

Build `LiveChat` on the bundle's `Conversations`, an `InMemoryLiveChatStore` and Symfony's `MockClock`; pass an
availability that the test switches to try the offline path.

```php
$chat = new LiveChat($conversations, new InMemoryLiveChatStore(), new MockClock('2026-12-05 10:00:00'));

$pass = $chat->start('Hello');
$chat->take($pass->chat, 'agent-1');

self::assertSame(ChatStatus::Active, $chat->chat($pass->chat)->status);
```
