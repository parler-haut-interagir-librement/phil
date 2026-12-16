<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

use DateTimeImmutable;
use Phil\InboundMailBundle\Domain\Exception\InvalidStoredMessage;
use SensitiveParameter;

/**
 * A message as it was received: its octets, the envelope recipients its input gave, and the moment it arrived, kept
 * under its key until it is incinerated.
 */
final readonly class RawMessage
{
    public const int MAX_RECIPIENTS = 100;

    /**
     * @var list<string>
     */
    public array $recipients;

    /**
     * @param list<string> $recipients the envelope recipients, normalized; empty when the input gave none
     *
     * @throws InvalidStoredMessage when the key is not a SHA-256 in hexadecimal, or a recipient is not an address
     */
    public function __construct(
        public string $key,
        #[SensitiveParameter]
        public string $raw,
        array $recipients,
        public DateTimeImmutable $receivedAt,
    ) {
        if (1 !== preg_match('/^[0-9a-f]{64}$/D', $key)) {
            throw InvalidStoredMessage::because('The key of a stored message is a SHA-256 in lowercase hexadecimal.');
        }

        $this->recipients = self::recipients($recipients);
    }

    /**
     * The key of a message: its Message-ID with its recipients when it has one, so that a message fetched twice, or
     * posted again by a relay that retries, is the same message; its octets otherwise.
     *
     * @param list<string> $recipients
     */
    public static function keyOf(?string $messageId, array $recipients, #[SensitiveParameter] string $raw): string
    {
        $messageId = null === $messageId ? '' : strtolower(trim($messageId, " \t<>"));

        if ('' === $messageId) {
            return hash('sha256', "raw\0".$raw);
        }

        $recipients = self::recipients($recipients);
        sort($recipients);

        return hash('sha256', "id\0".$messageId."\0".implode(',', $recipients));
    }

    /**
     * @param list<string> $recipients
     *
     * @return list<string>
     */
    private static function recipients(array $recipients): array
    {
        if (\count($recipients) > self::MAX_RECIPIENTS) {
            throw InvalidStoredMessage::because(\sprintf('A message is kept with %d envelope recipients at most.', self::MAX_RECIPIENTS));
        }

        $normalized = [];

        foreach ($recipients as $recipient) {
            $address = Address::normalize($recipient);

            if (null === $address) {
                throw InvalidStoredMessage::because('An envelope recipient is an email address.');
            }

            $normalized[$address] = $address;
        }

        return array_values($normalized);
    }
}
