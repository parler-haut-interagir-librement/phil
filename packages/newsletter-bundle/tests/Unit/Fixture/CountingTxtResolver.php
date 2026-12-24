<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Fixture;

use Override;
use Phil\MailAuthCheck\Contract\TxtResolver;
use RuntimeException;

/**
 * Counts the names it is asked for; without records, a resolver that breaks.
 */
final class CountingTxtResolver implements TxtResolver
{
    public int $read = 0;

    /**
     * @param ?array<string, list<string>> $records
     */
    public function __construct(private readonly ?array $records)
    {
    }

    #[Override]
    public function txt(string $asciiName): array
    {
        ++$this->read;

        if (null === $this->records) {
            throw new RuntimeException('The resolver is broken.');
        }

        return $this->records[$asciiName] ?? [];
    }
}
