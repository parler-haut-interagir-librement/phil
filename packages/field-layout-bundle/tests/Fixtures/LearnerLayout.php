<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Fixtures;

use Phil\FieldLayout\Attribute\LayoutTab;
use Phil\FieldLayout\Attribute\Place;
use Phil\FieldLayout\Width;

/**
 * A learner's record declared by attributes: the tests' layout `learner`.
 */
#[LayoutTab('identity', 'Identity')]
final class LearnerLayout
{
    #[Place('identity', width: Width::Half)]
    public ?string $name = null;

    #[Place('identity', width: Width::Half, editableWhen: ['var' => 'is_staff'])]
    public ?string $employer = null;
}
