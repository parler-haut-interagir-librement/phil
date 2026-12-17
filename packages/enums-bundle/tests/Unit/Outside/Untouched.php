<?php

declare(strict_types=1);

namespace Phil\EnumsBundle\Tests\Unit\Outside;

/**
 * An enum outside every allowed list, which only the test of the refusal names: it must still be unloaded after it.
 */
enum Untouched: string
{
    case Secret = 'secret';
}
