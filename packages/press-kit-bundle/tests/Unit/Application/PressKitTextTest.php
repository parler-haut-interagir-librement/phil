<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\PressKitBundle\Application\KitMedium;
use Phil\PressKitBundle\Application\PressKitText;
use Phil\PressKitBundle\Application\ShownPressKit;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Domain\PressRelease;
use Phil\PressKitBundle\Tests\Unit\Fixture\Kits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PressKitText::class)]
final class PressKitTextTest extends TestCase
{
    public function testTheKitIsWrittenInMarkdown(): void
    {
        $kit = Kits::full();

        self::assertSame(<<<'MD'
            # Lantern

            ## Fact sheet

            - **Developer:** Le Gnome Archiviste
            - **Release date:** 8 December 2026

            ## Description

            A game of lights.
            Played at night.

            ## History

            Started in 2024.

            ## Logos

            Do not stretch the logo.

            ## Features

            - Four players
            - No account needed

            ## Team

            ### Ada Lovelace, Designer

            Ada writes the rules.

            ### Alan Turing

            Alan draws.

            ## What the press says

            > Bright and kind.

            — The Daily Lamp <https://example.com/review>

            > Two lines
            > of praise.

            — A friend

            ## Awards

            - Best light, 2026

            ## Links

            - Site: <https://example.com>
            - Store: </store/lantern>

            ## Press contact

            Press office <press@example.com>

            MD, new PressKitText()->kit(new ShownPressKit($kit, $kit->releases)));
    }

    public function testTheCreditsAndTheLicensesOfTheFilesCloseTheText(): void
    {
        $shown = new ShownPressKit(Kits::bare(), [], [
            'a' => new KitMedium(1, 'Photo: X', 'CC-BY-4.0'),
            'b' => new KitMedium(1),
            'c' => new KitMedium(1, license: 'CC0-1.0'),
        ]);
        $files = ['photos/01-a.jpg' => 'a', 'photos/02-b.jpg' => 'b', 'photos/03-gone.jpg' => 'gone', 'team/01-c.png' => 'c'];

        self::assertSame("# Bare\n\n## Credits and licenses\n\n- `photos/01-a.jpg`: Photo: X, CC-BY-4.0\n- `team/01-c.png`: CC0-1.0\n", new PressKitText()->kit($shown, $files));
        self::assertSame("# Bare\n", new PressKitText()->kit($shown, ['photos/02-b.jpg' => 'b']));
    }

    public function testTheDayOfAReleaseIsTheOneItWasGiven(): void
    {
        foreach (['2026-12-26 00:00' => 'Europe/Paris', '2026-12-26 20:00' => 'America/Toronto'] as $date => $zone) {
            $release = new PressRelease('launch', 't', new DateTimeImmutable($date, new DateTimeZone($zone)), 'b');

            foreach ([$release, PressRelease::fromArray($release->toArray())] as $kept) {
                self::assertSame('releases/2026-12-26-launch.md', PressKitText::releaseFile($kept), $zone);
                self::assertStringContainsString("\n2026-12-26\n", new PressKitText()->release($kept));
            }
        }
    }

    public function testABareKitIsItsName(): void
    {
        self::assertSame("# Bare\n", new PressKitText()->kit(new ShownPressKit(Kits::bare(), [])));
    }

    public function testTheContactMayBeAnAddressAlone(): void
    {
        self::assertStringEndsWith("## Press contact\n\n<press@example.com>\n", new PressKitText()->kit(new ShownPressKit(new PressKit('k', 'n', contactEmail: 'press@example.com'), [])));
        self::assertStringEndsWith("## Press contact\n\nAda\n", new PressKitText()->kit(new ShownPressKit(new PressKit('k', 'n', contactName: 'Ada'), [])));
    }

    public function testTheHeadingsMayBeTranslated(): void
    {
        $text = new PressKitText(['facts' => 'Fiche', 'contact' => 'Relations de presse']);
        $kit = Kits::full();

        $markdown = $text->kit(new ShownPressKit($kit, []));

        self::assertStringContainsString("\n## Fiche\n", $markdown);
        self::assertStringContainsString("\n## Relations de presse\n", $markdown);
        self::assertStringContainsString("\n## Team\n", $markdown);
    }

    public function testAReleaseIsWrittenInMarkdown(): void
    {
        $kit = Kits::full();

        self::assertSame("# Lantern announced\n\n2026-10-01 — Montréal\n\n**A new game.**\n\nLantern is coming.\n", new PressKitText()->release($kit->releases[0]));
        self::assertSame("# Lantern is out\n\n2026-12-08\n\nLantern is out today.\n", new PressKitText()->release($kit->releases[1]));
        self::assertSame('releases/2026-10-01-announce.md', PressKitText::releaseFile($kit->releases[0]));
        self::assertSame('releases/2026-12-31-late.md', PressKitText::releaseFile(new PressRelease('late', 't', new DateTimeImmutable('2026-12-31 23:00:00 UTC'), 'b')));
    }
}
