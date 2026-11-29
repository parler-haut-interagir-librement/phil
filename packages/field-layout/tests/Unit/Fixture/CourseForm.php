<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Tests\Unit\Fixture;

use Phil\FieldLayout\Attribute\LayoutTab;
use Phil\FieldLayout\Attribute\Place;
use Phil\FieldLayout\Width;

#[LayoutTab('general', 'General')]
#[LayoutTab('pricing', 'Pricing')]
final class CourseForm
{
    #[Place('pricing', width: Width::Half, label: 'Price', instructions: 'Before taxes.', tip: 'In dollars.', warning: 'Public.', editableWhen: ['var' => 'is_staff'])]
    public ?int $price = null;

    #[Place('general', label: 'Title')]
    #[Place('pricing', handle: 'title_again', width: Width::Quarter)]
    public string $title = '';

    #[Place('general', visibleWhen: ['var' => 'title'], alwaysSave: true)]
    public ?string $summary = null;

    public ?string $notPlaced = null;
}
