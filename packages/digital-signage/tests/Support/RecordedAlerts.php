<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Support;

use DateTimeImmutable;
use Override;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Watch\ScreenAlerts;

final class RecordedAlerts implements ScreenAlerts
{
    /** @var list<array{string, string}> the identifier of the screen and its last contact */
    public array $told = [];

    #[Override]
    public function silent(Screen $screen, DateTimeImmutable $since): void
    {
        $this->told[] = [$screen->id, $since->format('H:i')];
    }
}
