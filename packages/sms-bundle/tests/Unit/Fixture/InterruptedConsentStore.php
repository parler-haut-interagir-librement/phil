<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\SmsBundle\Domain\ConsentRecord;
use Phil\SmsBundle\Domain\Contract\ConsentStoreInterface;

/**
 * A store during whose next `add()` another process acts, before the record is written or after.
 */
final class InterruptedConsentStore implements ConsentStoreInterface
{
    /**
     * @param ?Closure(): mixed $before
     * @param ?Closure(): mixed $after
     */
    public function __construct(
        private readonly ConsentStoreInterface $store,
        private ?Closure $before = null,
        private ?Closure $after = null,
    ) {
    }

    #[Override]
    public function add(ConsentRecord $record): void
    {
        [$before, $after, $this->before, $this->after] = [$this->before, $this->after, null, null];

        if ($before instanceof Closure) {
            $before();
        }

        $this->store->add($record);

        if ($after instanceof Closure) {
            $after();
        }
    }

    #[Override]
    public function latest(string $phone): ?ConsentRecord
    {
        return $this->store->latest($phone);
    }

    #[Override]
    public function holds(string $phone, string $messageDigest): bool
    {
        return $this->store->holds($phone, $messageDigest);
    }

    #[Override]
    public function history(string $phone): array
    {
        return $this->store->history($phone);
    }
}
