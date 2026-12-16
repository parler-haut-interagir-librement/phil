<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

use DateTimeImmutable;
use Phil\InboundMailBundle\Domain\Authentication\Authentication;
use Phil\InboundMailBundle\Domain\Authentication\Verdict;
use Phil\MimeReader\Mailbox;
use Phil\MimeReader\Part;

/**
 * A received message, read: who wrote it, to whom, about what, in which thread, its text, its reply, its attachments
 * and what the trusted servers said of it. The values come from the message and are not trusted: the HTML is neither
 * run nor cleaned, and addresses are as written.
 */
final readonly class InboundMessage
{
    /**
     * @param list<string>     $recipients  the envelope recipients, or the addressees of the message when its input gave none
     * @param list<string>     $references  the message identifiers of `References`, oldest first, without angle brackets
     * @param list<Attachment> $attachments every attachment, those of forwarded messages included, scanned; `kept()`
     *                                      says which the scan policy keeps
     */
    public function __construct(
        public string $key,
        public Part $part,
        public DateTimeImmutable $receivedAt,
        public array $recipients,
        public ?Mailbox $from,
        public string $subject,
        public ?string $messageId,
        public ?string $inReplyTo,
        public array $references,
        public ?string $text,
        public ?string $html,
        public string $reply,
        public array $attachments,
        public Authentication $authentication,
        public Verdict $verdict,
        public ?string $thread = null,
    ) {
    }

    /**
     * The subject without its reply and forward prefixes, in lowercase, to find a thread probably when the headers that
     * name it are lost.
     */
    public function threadSubject(): string
    {
        return ThreadSubject::normalize($this->subject);
    }

    /**
     * The attachments the scan policy keeps.
     *
     * @return list<Attachment>
     */
    public function keptAttachments(): array
    {
        return array_values(array_filter($this->attachments, static fn (Attachment $attachment): bool => $attachment->kept()));
    }
}
