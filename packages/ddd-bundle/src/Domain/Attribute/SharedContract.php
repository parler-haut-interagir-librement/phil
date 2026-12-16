<?php

declare(strict_types=1);

namespace Phil\DddBundle\Domain\Attribute;

use Attribute;

/**
 * Marks an interface of a context that another context may use: the context publishes it, and keeps its promise.
 *
 * Every other class of the context stays its own. The attribute is the decision written in the code: the Deptrac rules
 * of the application let another context reach the classes that carry it, and nothing else of the context. The
 * `philDdd.sharedContractNotInterface` rule of the bundle's PHPStan extension refuses it on anything but an interface.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class SharedContract
{
}
