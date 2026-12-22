<?php

declare(strict_types=1);

namespace Phil\Bench\Report;

enum Format: string
{
    case Table = 'table';
    case Json = 'json';
}
