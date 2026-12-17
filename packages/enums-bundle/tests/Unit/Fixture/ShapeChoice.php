<?php

declare(strict_types=1);

namespace Phil\EnumsBundle\Tests\Unit\Fixture;

use Symfony\Component\Form\Attribute\FormField;
use Symfony\Component\Form\Extension\Core\Type\EnumType;

/**
 * A field whose labels a closure computes in the attribute itself, as Symfony 8.3 accepts it in `#[FormField]`.
 */
final class ShapeChoice
{
    #[FormField(EnumType::class, options: ['class' => Shape::class, 'choice_label' => static function (Shape $shape): string {
        return strtoupper($shape->name);
    }])]
    public ?Shape $shape = null;
}
