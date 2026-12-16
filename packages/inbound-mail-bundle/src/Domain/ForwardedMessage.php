<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

use DateTimeImmutable;
use Phil\MimeReader\Mailbox;
use Phil\MimeReader\Part;

/**
 * A message held in another (`message/rfc822`, `message/global`), as a forward carries it: who wrote it, about what and
 * when, as written. It says where an attachment comes from when the outer message and the forwarded one both hold an
 * `invoice.pdf`; nothing in it is authenticated.
 */
final readonly class ForwardedMessage
{
    /**
     * The formats of an RFC 5322 date, the day name and the seconds optional; any other text reads as no date, never
     * as a relative one such as "now".
     */
    private const array DATE_FORMATS = ['D, j M Y H:i:s O', 'j M Y H:i:s O', 'D, j M Y H:i O', 'j M Y H:i O'];

    public function __construct(
        public ?Mailbox $from,
        public string $subject,
        public ?string $messageId,
        public ?DateTimeImmutable $sentAt,
    ) {
    }

    public static function of(Part $message): self
    {
        $messageId = trim($message->headers->get('Message-ID') ?? '', " \t<>");

        return new self(
            $message->headers->mailboxes('From', 1)[0] ?? null,
            $message->headers->decoded('Subject') ?? '',
            '' === $messageId ? null : $messageId,
            self::date($message->headers->get('Date') ?? ''),
        );
    }

    private static function date(string $value): ?DateTimeImmutable
    {
        // Comments such as "(EST)" and folded lines become spaces first, as RFC 5322 allows both: a space of a format
        // takes any run of them, not a line break.
        $value = trim((string) preg_replace('/\([^()]*\)|\s+/', ' ', $value));

        foreach (self::DATE_FORMATS as $format) {
            // Every field down to the minutes is read, so the seconds left out are zero, not those of the clock.
            $date = DateTimeImmutable::createFromFormat($format, $value);

            if (false !== $date) {
                return $date;
            }
        }

        return null;
    }
}
