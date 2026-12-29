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

    #[Override]
    public function transactional(Closure $func): mixed
    {
        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;

        if ($meanwhile instanceof Closure) {
            $meanwhile();
        }

        return parent::transactional($func);
    }
}
