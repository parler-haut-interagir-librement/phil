<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\PressKitBundle\Domain\Biography;
use Phil\PressKitBundle\Domain\Fact;
use Phil\PressKitBundle\Domain\Link;
use Phil\PressKitBundle\Domain\Logo;
use Phil\PressKitBundle\Domain\LogoVariant;
use Phil\PressKitBundle\Domain\Photo;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Domain\PressRelease;
use Phil\PressKitBundle\Domain\Quote;

/**
 * The kits of the tests: a full one, with every part, and a bare one.
 */
final class Kits
{
    public const string LOGO = '0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a01';

    public const string DARK_LOGO = '0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a02';

    public const string PHOTO = '0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a03';

    public const string PORTRAIT = '0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5a04';

    private function __construct()
    {
    }

    public static function full(bool $published = true): PressKit
    {
        return new PressKit(
            key: 'lantern',
            name: 'Lantern',
            published: $published,
            facts: [new Fact('Developer', 'Le Gnome Archiviste'), new Fact('Release date', '8 December 2026')],
            description: "A game of lights.\nPlayed at night.",
            history: 'Started in 2024.',
            features: ['Four players', 'No account needed'],
            logos: [new Logo(self::LOGO, LogoVariant::Light), new Logo(self::DARK_LOGO, LogoVariant::Dark)],
            logoGuidelines: 'Do not stretch the logo.',
            photos: [new Photo(self::PHOTO, 'The lantern at night'), new Photo(self::LOGO)],
            biographies: [new Biography('Ada Lovelace', 'Ada writes the rules.', 'Designer', self::PORTRAIT), new Biography('Alan Turing', 'Alan draws.')],
            releases: [
                new PressRelease('announce', 'Lantern announced', new DateTimeImmutable('2026-10-01 14:00:00 UTC'), 'Lantern is coming.', dateline: 'Montréal', summary: 'A new game.'),
                new PressRelease('launch', 'Lantern is out', new DateTimeImmutable('2026-12-08 14:00:00 UTC'), 'Lantern is out today.', new DateTimeImmutable('2026-12-08 14:00:00 UTC')),
            ],
            quotes: [new Quote('Bright and kind.', 'The Daily Lamp', 'https://example.com/review'), new Quote("Two lines\nof praise.", 'A friend')],
            awards: ['Best light, 2026'],
            links: [new Link('Site', 'https://example.com'), new Link('Store', '/store/lantern')],
            contactName: 'Press office',
            contactEmail: 'press@example.com',
        );
    }

    public static function bare(string $key = 'bare', bool $published = true): PressKit
    {
        return new PressKit($key, 'Bare', $published);
    }
}
