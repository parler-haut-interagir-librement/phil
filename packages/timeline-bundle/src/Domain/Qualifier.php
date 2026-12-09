<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain;

/**
 * What is said of a date: that it is so, about so, on or before it, on or after it.
 */
enum Qualifier: string
{
    case Exact = 'exact';
    case Circa = 'circa';
    case Before = 'before';
    case After = 'after';
}
