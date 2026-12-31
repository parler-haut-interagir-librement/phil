<?php

declare(strict_types=1);

namespace Phil\EmailPreview;

/**
 * How an email is sent, which its rendering does not say: whether it goes out in bulk, the headers the sender adds, and
 * the values that identify its recipient — the address, an identifier — which no image address may carry.
 */
final readonly class Sending
{
    /** @var array<string, string> the headers, their names in lowercase */
    public array $headers;

    /** @var list<string> */
    public array $recipientTokens;

    /**
     * @param array<string, string> $headers         the headers by name, whatever their case
     * @param list<string>          $recipientTokens the values that identify the recipient; empty ones are left out
     */
    public function __construct(
        public bool $bulk = false,
        array $headers = [],
        array $recipientTokens = [],
    ) {
        $lowercase = [];

        foreach ($headers as $name => $value) {
            $lowercase[strtolower($name)] = $value;
        }

        $this->headers = $lowercase;
        $this->recipientTokens = array_values(array_filter($recipientTokens, static fn (string $token): bool => '' !== $token));
    }

    /**
     * A bulk sending, as a newsletter or a campaign: it owes the headers of a one-click unsubscription.
     *
     * @param array<string, string> $headers
     * @param list<string>          $recipientTokens
     */
    public static function bulk(array $headers = [], array $recipientTokens = []): self
    {
        return new self(true, $headers, $recipientTokens);
    }

    /**
     * The value of a header, whatever the case of its name, or `null` when the sending does not add it.
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Whether a text holds a value of the recipient, in any case, any of its characters encoded for an address.
     *
     * @internal
     */
    public function carriesRecipient(string $text): bool
    {
        return array_any($this->recipientTokens, static fn (string $token): bool => 1 === preg_match(self::pattern($token), $text));
    }

    /**
     * The text with `[recipient]` in place of each value of the recipient.
     *
     * @internal
     */
    public function redact(string $text): string
    {
        $tokens = $this->recipientTokens;
        // `ana` replaced before `ana@a.test` would leave `@a.test`.
        usort($tokens, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

        // A NUL stands for the mark meanwhile, which a value such as `recipient` would otherwise be found in.
        foreach ($tokens as $token) {
            $text = preg_replace(self::pattern($token), "\0", $text) ?? "\0";
        }

        return str_replace("\0", '[recipient]', $text);
    }

    /**
     * One pattern a value, since those of every recipient of an email would be too large for one.
     */
    private static function pattern(string $token): string
    {
        $bytes = array_map(
            static fn (string $byte): string => \sprintf('(?:%s|%%(?:%02X|%02X)%s)', preg_quote($byte, '~'), \ord(strtolower($byte)[0]), \ord(strtoupper($byte)[0]), ' ' === $byte ? '|\+' : ''),
            str_split($token),
        );

        return '~'.implode('', $bytes).'~i';
    }
}
