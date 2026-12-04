<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Fixtures;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;

/**
 * A checkbox of the application's own, whose parent is CheckboxType.
 *
 * @extends AbstractType<bool>
 */
final class ConsentType extends AbstractType
{
    #[Override]
    public function getParent(): string
    {
        return CheckboxType::class;
    }
}
