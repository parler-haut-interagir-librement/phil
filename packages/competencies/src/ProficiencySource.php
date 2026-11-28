<?php

declare(strict_types=1);

namespace Phil\Competencies;

/**
 * Where the state of a competency comes from: a rating of it, the rule over its children, or nothing yet.
 */
enum ProficiencySource: string
{
    case Rated = 'rated';
    case Aggregated = 'aggregated';
    case None = 'none';
}
