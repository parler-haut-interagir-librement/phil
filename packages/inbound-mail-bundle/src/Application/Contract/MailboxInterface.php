<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Application\Contract;

/**
 * A mailbox read for the messages it received, such as an IMAP folder: each unread message, then an acknowledgment
 * once it is kept, so that the next reading passes over it.
 */
interface MailboxInterface
{
    /**
     * The raw unread messages, by an identifier the mailbox gives, at most `$limit`; the connection may last until the
     * iteration ends.
     *
     * @return iterable<int|string, string>
     */
    public function unread(int $limit): iterable;

    /**
     * Marks a message read, while its reading lasts.
     */
    public function acknowledge(string $id): void;
}
