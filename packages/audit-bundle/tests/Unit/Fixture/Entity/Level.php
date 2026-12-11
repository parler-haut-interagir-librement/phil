<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Tests\Unit\Fixture\Entity;

enum Level: string
{
    case Basic = 'basic';
    case Gold = 'gold';
}
