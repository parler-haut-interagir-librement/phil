<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Rendering;

/**
 * The words of a screen, in English by default: the application passes those of its translator. `{time}`, `{count}`,
 * `{filled}` and `{capacity}` are filled in; the time is written with the PHP date format `timeFormat`.
 */
final readonly class ScreenTexts
{
    public function __construct(
        public string $language = 'en',
        public string $timeFormat = 'H:i',
        public string $clock = 'Time',
        public string $programme = 'Now and next',
        public string $now = 'Now',
        public string $next = 'Next',
        public string $nothingNow = 'Nothing under way',
        public string $nothingNext = 'Nothing else today',
        public string $onDuty = 'On duty',
        public string $nobodyOnDuty = 'No post under way',
        public string $filledPlaces = '{filled} of {capacity}',
        public string $missingShifts = 'Shifts to fill',
        public string $nothingMissing = 'Every shift is filled',
        public string $missingPlaces = '{count} missing',
        public string $critical = 'Critical',
        public string $announcements = 'Announcements',
        public string $lastUpdated = 'Offline — last updated at {time}',
    ) {
    }
}
