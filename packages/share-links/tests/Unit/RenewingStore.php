<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Tests\Unit;

use Phil\ShareLinks\Contract\RenewsPasswordHash;
use Phil\ShareLinks\Contract\ShareLinkStore;

interface RenewingStore extends ShareLinkStore, RenewsPasswordHash
{
}
