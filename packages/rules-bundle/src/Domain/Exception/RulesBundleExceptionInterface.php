<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Domain\Exception;

use Throwable;

/**
 * Every exception the bundle throws, for an application that catches them together. The exceptions of phil/rules — a
 * refused rule, a bound passed — keep their own interface, `Phil\Rules\Exception\RulesException`.
 */
interface RulesBundleExceptionInterface extends Throwable
{
}
