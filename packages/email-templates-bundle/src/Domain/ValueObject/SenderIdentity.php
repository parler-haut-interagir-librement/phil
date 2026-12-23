<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Domain\ValueObject;

use Phil\EmailTemplatesBundle\Domain\Exception\InvalidTemplate;

/**
 * Who sends an email, as every commercial electronic message must say under CASL (s. 6(2)) and its regulations: the
 * name the sender does business under, its mailing address, and a telephone number, an email address or a web address
 * to reach it.
 */
final readonly class SenderIdentity
{
    public const int MAX_LENGTH = 500;

    /**
     * @throws InvalidTemplate when a part is blank or too long
     */
    public function __construct(
        public string $name,
        public string $mailingAddress,
        public string $contact,
    ) {
        foreach (['name' => $name, 'mailing address' => $mailingAddress, 'contact' => $contact] as $part => $value) {
            if ('' === trim($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > self::MAX_LENGTH) {
                throw InvalidTemplate::because(\sprintf('The %s of a sender is UTF-8 text of 1 to %d characters.', $part, self::MAX_LENGTH));
            }
        }
    }

    /**
     * What the layout reads as `sender`.
     *
     * @return array{name: string, mailing_address: string, contact: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'mailing_address' => $this->mailingAddress, 'contact' => $this->contact];
    }

    /**
     * Whether a text names the sender in full, however its lines are broken.
     */
    public function isIn(string $text): bool
    {
        $text = self::withoutSpaces($text);

        return array_all($this->toArray(), static fn (string $part): bool => str_contains($text, self::withoutSpaces($part)));
    }

    public function toText(): string
    {
        return implode("\n", $this->toArray());
    }

    private static function withoutSpaces(string $text): string
    {
        return (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $text);
    }
}
