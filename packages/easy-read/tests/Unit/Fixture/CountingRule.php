<?php

declare(strict_types=1);

namespace Phil\EasyRead\Tests\Unit\Fixture;

use Override;
use Phil\EasyRead\Contract\RuleInterface;
use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Level;

/**
 * A rule that finds as many things as it is told, and counts how many the checker read.
 */
final class CountingRule implements RuleInterface
{
    public int $pulled = 0;

    public function __construct(
        private readonly string $id,
        private readonly int $findings,
    ) {
    }

    #[Override]
    public function id(): string
    {
        return $this->id;
    }

    #[Override]
    public function check(Document $document, Level $level, string $language): iterable
    {
        for ($i = 1; $i <= $this->findings; ++$i) {
            ++$this->pulled;

            yield new Finding($this->id, 1, 1, 'Un.');
        }
    }
}
