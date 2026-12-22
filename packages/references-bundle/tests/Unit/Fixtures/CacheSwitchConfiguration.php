<?php

declare(strict_types=1);

namespace Phil\ReferencesBundle\Tests\Unit\Fixtures;

use ArrayObject;
use Doctrine\ORM\Configuration;

/**
 * Notes who switches the second-level cache, whose package the tests do not install; its clones share the notes.
 */
final class CacheSwitchConfiguration extends Configuration
{
    /**
     * @param ArrayObject<int, array{Configuration, bool}> $switches
     */
    public function __construct(
        public readonly ArrayObject $switches = new ArrayObject(),
    ) {
        parent::__construct();
    }

    public function setSecondLevelCacheEnabled(bool $flag = true): void
    {
        $this->switches->append([$this, $flag]);
    }
}
