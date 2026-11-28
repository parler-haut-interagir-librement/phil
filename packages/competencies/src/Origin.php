<?php

declare(strict_types=1);

namespace Phil\Competencies;

/**
 * Where a framework comes from: written in the application, or read from a CASE package, whose competencies are CASE
 * items.
 */
enum Origin: string
{
    case Local = 'local';
    case Case = 'case';
}
