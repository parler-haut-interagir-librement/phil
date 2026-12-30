<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Tests\Unit;

use Phil\ShareLinks\Contract\MarksShareLinks;
use Phil\ShareLinks\Contract\ShareLinkStore;

interface MarkingStore extends ShareLinkStore, MarksShareLinks
{
}
