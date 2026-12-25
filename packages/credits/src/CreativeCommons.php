<?php

declare(strict_types=1);

namespace Phil\Credits;

/**
 * The Creative Commons licences, by the code of their address.
 */
enum CreativeCommons: string
{
    case By = 'by';
    case BySa = 'by-sa';
    case ByNc = 'by-nc';
    case ByNcSa = 'by-nc-sa';
    case ByNd = 'by-nd';
    case ByNcNd = 'by-nc-nd';
}
