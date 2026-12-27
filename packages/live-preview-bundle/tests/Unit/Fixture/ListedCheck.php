<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Fixture;

use Override;
use Phil\LivePreviewBundle\Application\CheckLevel;
use Phil\LivePreviewBundle\Application\CheckResult;
use Phil\LivePreviewBundle\Application\Contract\PreviewCheck;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use RuntimeException;

/**
 * Finds as many results as it is told, then fails when it is told to.
 */
final class ListedCheck implements PreviewCheck
{
    public int $given = 0;

    public function __construct(private readonly int $results = 0, private readonly bool $fails = false)
    {
    }

    #[Override]
    public function check(PreviewPage $page, PreviewRequest $request): iterable
    {
        for ($number = 1; $number <= $this->results; ++$number) {
            ++$this->given;

            yield new CheckResult(CheckLevel::Notice, 'Result '.$number);
        }

        if ($this->fails) {
            throw new RuntimeException('The dictionary is unreachable.');
        }
    }
}
