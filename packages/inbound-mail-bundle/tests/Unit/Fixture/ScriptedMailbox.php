<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Fixture;

use Override;
use Phil\InboundMailBundle\Application\Contract\MailboxInterface;
use Phil\InboundMailBundle\Infrastructure\Imap\Exception\ImapFailed;

/**
 * A mailbox of messages given, which records the limit asked and the messages acknowledged; it fails on reading when
 * told to, after its messages.
 */
final class ScriptedMailbox implements MailboxInterface
{
    public ?int $limit = null;

    /**
     * @var list<string>
     */
    public array $acknowledged = [];

    /**
     * @param array<int|string, string> $messages
     */
    public function __construct(
        private readonly array $messages,
        private readonly bool $fail = false,
    ) {
    }

    #[Override]
    public function unread(int $limit): iterable
    {
        $this->limit = $limit;

        yield from $this->messages;

        if ($this->fail) {
            throw ImapFailed::because('The IMAP server closed the connection.');
        }
    }

    #[Override]
    public function acknowledge(string $id): void
    {
        $this->acknowledged[] = $id;
    }
}
