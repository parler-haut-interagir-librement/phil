<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Domain\Exception;

use Throwable;

/**
 * Every refusal of the bundle, to catch them together.
 */
interface SecretSantaRefusal extends Throwable
{
}
