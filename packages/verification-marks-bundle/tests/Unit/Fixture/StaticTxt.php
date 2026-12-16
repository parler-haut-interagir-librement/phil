<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Fixture;

use Override;
use Phil\VerificationMarksBundle\Application\Contract\TxtRecordsInterface;
use Phil\VerificationMarksBundle\Application\Exception\ProofUnreachable;

/**
 * The DNS as one test sees it: the TXT records of each name, a name whose lookup fails, and the names asked in order.
 */
final class StaticTxt implements TxtRecordsInterface
{
    /** @var list<string> */
    public array $asked = [];

    /** @var array<string, list<string>|null> */
    private array $records = [];

    /**
     * @param list<string> $records
     */
    public function set(string $name, array $records): void
    {
        $this->records[$name] = $records;
    }

    public function fail(string $name): void
    {
        $this->records[$name] = null;
    }

    #[Override]
    public function txt(string $name): array
    {
        $this->asked[] = $name;

        if (\array_key_exists($name, $this->records) && null === $this->records[$name]) {
            throw ProofUnreachable::dns($name);
        }

        return $this->records[$name] ?? [];
    }
}
