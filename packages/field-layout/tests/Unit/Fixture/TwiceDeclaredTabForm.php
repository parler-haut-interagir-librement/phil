<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Tests\Unit\Fixture;

use Phil\FieldLayout\Attribute\LayoutTab;
use Phil\FieldLayout\Attribute\Place;

#[LayoutTab('general', 'General')]
#[LayoutTab('general', 'Again')]
final class TwiceDeclaredTabForm
{
    #[Place('general')]
    public string $title = '';
}
