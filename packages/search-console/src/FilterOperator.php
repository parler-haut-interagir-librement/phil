<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

/**
 * How a filter compares a dimension with its expression; the two regex operators read RE2 syntax, on Google's side.
 */
enum FilterOperator: string
{
    case Equals = 'equals';
    case NotEquals = 'notEquals';
    case Contains = 'contains';
    case NotContains = 'notContains';
    case IncludingRegex = 'includingRegex';
    case ExcludingRegex = 'excludingRegex';
}
