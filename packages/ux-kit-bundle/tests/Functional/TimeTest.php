<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use DateTimeImmutable;
use Locale;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Error\RuntimeError;

/**
 * `Time`: a moment written by ICU in the language of the page, inside a `time` machines read, its zone named when it
 * counts, and the values its controller reads to write it again in the reader's zone.
 */
#[CoversNothing]
final class TimeTest extends KitTestCase
{
    /** 19:30 in UTC, 14:30 in Toronto, a date that differs from one side of the world to the other. */
    private const string MOMENT = '2026-12-20T19:30:00+00:00';

    private string $locale;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->locale = Locale::getDefault();
        Locale::setDefault('en');
    }

    #[Override]
    protected function tearDown(): void
    {
        Locale::setDefault($this->locale);
        parent::tearDown();
    }

    public function testADateWrittenInTheLanguageOfThePage(): void
    {
        Locale::setDefault('fr');

        self::assertSame(
            '<time datetime="2026-12-20">20 déc. 2026</time>',
            $this->time(),
        );
    }

    public function testTheLanguageGivenIsWrittenInLang(): void
    {
        self::assertSame(
            '<time datetime="2026-12-20" lang="fr-CA">20 décembre 2026</time>',
            $this->time('dateStyle="long" locale="fr_CA"'),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function styles(): iterable
    {
        yield 'a short date' => ['dateStyle="short"', '20/12/2026'];
        yield 'a long date' => ['dateStyle="long"', '20 décembre 2026'];
        yield 'a full date' => ['dateStyle="full"', 'dimanche 20 décembre 2026'];
        yield 'a time alone' => ['dateStyle="none" timeStyle="short"', '19:30'];
        yield 'a time with its seconds' => ['dateStyle="none" timeStyle="medium"', '19:30:00'];
        yield 'both' => ['dateStyle="long" timeStyle="short"', '20 décembre 2026 à 19:30'];
        yield 'neither, the date staying' => ['dateStyle="none" timeStyle="none"', '20 déc. 2026'];
    }

    #[DataProvider('styles')]
    public function testEachStyleOfTheDateAndTheTime(string $props, string $text): void
    {
        self::assertStringContainsString('>'.$text.'</time>', $this->time($props.' locale="fr"'));
    }

    public function testATimeIsAnInstantAndADateADay(): void
    {
        self::assertStringContainsString('datetime="2026-12-20T19:30:00+00:00"', $this->time('timeStyle="short"'));
        self::assertStringContainsString('datetime="2026-12-20"', $this->time('timeStyle="none"'));
    }

    public function testTheZoneOfTheServerMovesTheDateAndTheTime(): void
    {
        $html = $this->time('dateStyle="long" timeStyle="short" timezone="Pacific/Kiritimati" locale="fr"');

        self::assertStringContainsString('datetime="2026-12-21T09:30:00+14:00"', $html);
        self::assertStringContainsString('>21 décembre 2026 à 09:30</time>', $html);
        self::assertStringContainsString('datetime="2026-12-21"', $this->time('timezone="Pacific/Kiritimati"'));
    }

    public function testTheZoneNamedWhenItCounts(): void
    {
        self::assertStringContainsString(
            '>20 décembre 2026 à 14:30 (UTC−5)</time>',
            $this->time('dateStyle="long" timeStyle="short" timezone="America/Toronto" locale="fr" hasZone'),
        );
        self::assertStringContainsString(
            '>2:30 PM (Eastern Standard Time)</time>',
            str_replace("\u{202F}", ' ', $this->time('dateStyle="none" timeStyle="short" timezone="America/Toronto" hasZone zoneStyle="long"')),
        );
    }

    public function testADateAloneNamesNoZone(): void
    {
        self::assertStringContainsString('>Dec 20, 2026</time>', $this->time('timezone="America/Toronto" hasZone'));
    }

    public function testALocalTimeCarriesWhatItsControllerReads(): void
    {
        self::assertSame(
            '<time datetime="2026-12-20T14:30:00-05:00" lang="fr" data-time-locale-value="fr" data-time-date-style-value="long"'
            .' data-time-time-style-value="short" data-time-zone-style-value="short"'
            .' data-time-label-value="{time} (votre heure, {zone})" data-controller="time">'
            .'20 décembre 2026 à 14:30 (UTC−5)</time>',
            $this->time('dateStyle="long" timeStyle="short" timezone="America/Toronto" locale="fr" isLocal'),
        );
    }

    public function testALocalTimeSpeaksTheLanguageOfThePageByDefault(): void
    {
        $html = $this->time('timeStyle="short" isLocal');

        self::assertStringContainsString('data-time-locale-value=""', $html);
        self::assertStringContainsString('data-time-label-value="{time} (your time, {zone})"', $html);
        self::assertStringNotContainsString(' lang=', $html);
    }

    public function testALocalDateKeepsTheInstantForItsController(): void
    {
        $html = $this->time('isLocal');

        self::assertStringContainsString('datetime="2026-12-20T19:30:00+00:00"', $html);
        self::assertStringContainsString('>Dec 20, 2026</time>', $html);
    }

    public function testTheElementHasNoClassOfItsOwnAndTakesThoseGiven(): void
    {
        self::assertStringNotContainsString('class=', $this->time());
        self::assertStringContainsString('class="isMuted" id="t"', $this->time('class="isMuted" id="t"'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function missing(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
    }

    #[DataProvider('missing')]
    public function testAMissingMomentWritesNothing(mixed $datetime): void
    {
        self::assertSame('', $this->render('<twig:Time :datetime="d" timeStyle="short" isLocal />', ['d' => $datetime]));
    }

    public function testAStringAndATimestampAreReadAsTheFilterDateReadsThem(): void
    {
        self::assertStringContainsString('datetime="2026-12-20"', $this->render('<twig:Time datetime="2026-12-20 19:30" />'));
        self::assertStringContainsString('datetime="2026-12-20T19:30:00+00:00"', $this->render('<twig:Time :datetime="1797795000" timeStyle="short" />'));
    }

    public function testAStringThatIsNoDateFailsAsTheFilterDateDoes(): void
    {
        $this->expectException(RuntimeError::class);

        $this->render('<twig:Time datetime="not a date" />');
    }

    public function testAZoneThatDoesNotExistFails(): void
    {
        $this->expectException(RuntimeError::class);

        $this->time('timezone="Mars/Olympus_Mons"');
    }

    public function testTheWordsAreEscaped(): void
    {
        $html = $this->time('timeStyle="short" isLocal locale="en" data-x="<b>"');

        self::assertStringContainsString('data-x="&lt;b&gt;"', $html);
        self::assertStringNotContainsString('<b>', $html);
    }

    private function time(string $props = ''): string
    {
        return $this->render('<twig:Time :datetime="d" '.$props.' />', ['d' => new DateTimeImmutable(self::MOMENT)]);
    }
}
