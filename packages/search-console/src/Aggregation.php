<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

/**
 * How a report counts the results of one search: by property, each search once, or by page, each page it showed.
 */
enum Aggregation: string
{
    /** The API's choice: by page when the rows are grouped or filtered by page, by property otherwise. */
    case Auto = 'auto';
    case ByProperty = 'byProperty';
    case ByPage = 'byPage';
    case ByNewsShowcasePanel = 'byNewsShowcasePanel';
}
