<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * `RelativeTime`: the moment written whole by ICU, never in a fixed format nor in a `title`, and the values its
 * controller reads to write how long ago it was.
 */
#[CoversNothing]
final class RelativeTimeTest extends KitTestCase
{
    public function testTheMomentWrittenByTheServer(): void
    {
        self::assertSame(
            '<time datetime="2026-03-01T10:00:00+00:00" lang="fr-CA" data-relative-time-locale-value="fr_CA" data-relative-time-length-value="short" data-relative-time-limit-value="60" data-controller="relative-time">1 mars 2026, 10 h 00</time>',
            $this->moment('locale="fr_CA" length="short" :limit="60"'),
        );
    }

    public function testTheStylesAndTheZoneOfTheServer(): void
    {
        $html = $this->moment('dateStyle="full" timeStyle="none" timezone="Pacific/Kiritimati" locale="fr"');

        self::assertStringContainsString('datetime="2026-03-02T00:00:00+14:00"', $html);
        self::assertStringEndsWith('>lundi 2 mars 2026</time>', $html);
    }

    public function testNothingForAMissingMoment(): void
    {
        self::assertSame('', $this->render('<twig:RelativeTime :datetime="null" />'));
        self::assertSame('', $this->render('<twig:RelativeTime datetime="" />'));
    }

    private function moment(string $props): string
    {
        return $this->render('<twig:RelativeTime :datetime="d" '.$props.' />', ['d' => new DateTimeImmutable('2026-03-01 10:00:00+00:00')]);
    }
}
