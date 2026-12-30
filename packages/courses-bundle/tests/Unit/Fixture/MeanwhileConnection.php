<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Fixture;

use Closure;
use Doctrine\DBAL\Connection;
use Override;

/**
 * A connection on which another request acts once, just before the next transaction.
 */
final class MeanwhileConnection extends Connection
{
    /** @var ?Closure(): mixed */
    public ?Closure $meanwhile = null;

    /** How many transactions run before it. */
    public int $after = 0;

    #[Override]
    public function transactional(Closure $func): mixed
    {
        if ($this->after > 0) {
            --$this->after;

            return parent::transactional($func);
        }

        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;

        if ($meanwhile instanceof Closure) {
            $meanwhile();
        }

        return parent::transactional($func);
    }
}
