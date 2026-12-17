<?php

declare(strict_types=1);

namespace Phil\OpenData;

/**
 * The types of the Frictionless Table Schema a field may take.
 */
enum FieldType: string
{
    case String = 'string';
    case Integer = 'integer';
    case Number = 'number';
    case Boolean = 'boolean';
    case Date = 'date';
}
