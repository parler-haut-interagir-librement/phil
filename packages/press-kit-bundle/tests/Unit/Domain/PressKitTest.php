<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\PressKitBundle\Domain\Biography;
use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;
use Phil\PressKitBundle\Domain\Fact;
use Phil\PressKitBundle\Domain\Link;
use Phil\PressKitBundle\Domain\Logo;
use Phil\PressKitBundle\Domain\Photo;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Domain\PressRelease;
use Phil\PressKitBundle\Domain\Quote;
use Phil\PressKitBundle\Domain\Text;
use Phil\PressKitBundle\Domain\Values;
use Phil\PressKitBundle\Tests\Unit\Fixture\Kits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PressKit::class)]
#[CoversClass(Fact::class)]
#[CoversClass(Logo::class)]
#[CoversClass(Photo::class)]
#[CoversClass(Biography::class)]
#[CoversClass(PressRelease::class)]
#[CoversClass(Quote::class)]
#[CoversClass(Link::class)]
#[CoversClass(Text::class)]
#[CoversClass(Values::class)]
#[CoversClass(InvalidPressKit::class)]
final class PressKitTest extends TestCase
{
    public function testAFullKitIsWrittenAsAnArrayAndReadBack(): void
    {
        $kit = Kits::full();

        self::assertSame([
            'key' => 'lantern',
            'name' => 'Lantern',
            'published' => true,
            'facts' => [['label' => 'Developer', 'value' => 'Le Gnome Archiviste'], ['label' => 'Release date', 'value' => '8 December 2026']],
            'description' => "A game of lights.\nPlayed at night.",
            'history' => 'Started in 2024.',
            'features' => ['Four players', 'No account needed'],
            'logos' => [['medium' => Kits::LOGO, 'variant' => 'light', 'label' => null], ['medium' => Kits::DARK_LOGO, 'variant' => 'dark', 'label' => null]],
            'logo_guidelines' => 'Do not stretch the logo.',
            'photos' => [['medium' => Kits::PHOTO, 'caption' => 'The lantern at night'], ['medium' => Kits::LOGO, 'caption' => null]],
            'biographies' => [
                ['name' => 'Ada Lovelace', 'role' => 'Designer', 'text' => 'Ada writes the rules.', 'portrait' => Kits::PORTRAIT],
                ['name' => 'Alan Turing', 'role' => null, 'text' => 'Alan draws.', 'portrait' => null],
            ],
            'releases' => [
                ['key' => 'announce', 'title' => 'Lantern announced', 'date' => '2026-10-01T14:00:00Z', 'embargo' => null, 'dateline' => 'Montréal', 'summary' => 'A new game.', 'body' => 'Lantern is coming.'],
                ['key' => 'launch', 'title' => 'Lantern is out', 'date' => '2026-12-08T14:00:00Z', 'embargo' => '2026-12-08T14:00:00Z', 'dateline' => null, 'summary' => null, 'body' => 'Lantern is out today.'],
            ],
            'quotes' => [
                ['text' => 'Bright and kind.', 'source' => 'The Daily Lamp', 'url' => 'https://example.com/review'],
                ['text' => "Two lines\nof praise.", 'source' => 'A friend', 'url' => null],
            ],
            'awards' => ['Best light, 2026'],
            'links' => [['label' => 'Site', 'url' => 'https://example.com'], ['label' => 'Store', 'url' => '/store/lantern']],
            'contact_name' => 'Press office',
            'contact_email' => 'press@example.com',
            'language' => null,
        ], $kit->toArray());
        self::assertEquals($kit, PressKit::fromArray($kit->toArray()));
    }

    public function testABareKitIsReadWithItsListsEmpty(): void
    {
        $kit = PressKit::fromArray(['key' => 'bare', 'name' => ' Bare ', 'published' => false]);

        self::assertEquals(Kits::bare(published: false), $kit);
        self::assertSame('Bare', $kit->name);
        self::assertSame([], $kit->media());
        self::assertNull($kit->description);
        self::assertNull($kit->contactEmail);
    }

    public function testTheTextsOfTheKitAreChecked(): void
    {
        $kit = new PressKit('k', ' Name ', description: " a\r\nb ", history: '  ', features: [' f '], logoGuidelines: ' g ', awards: [' w '], contactName: ' c ', contactEmail: ' p@e.ca ');

        self::assertSame(['Name', "a\nb", null, ['f'], 'g', ['w'], 'c', 'p@e.ca'], [$kit->name, $kit->description, $kit->history, $kit->features, $kit->logoGuidelines, $kit->awards, $kit->contactName, $kit->contactEmail]);
        self::assertFalse($kit->published);
    }

    /**
     * @return iterable<string, array{callable(): mixed, string}>
     */
    public static function badKits(): iterable
    {
        yield 'key' => [static fn (): PressKit => new PressKit('Bad', 'n'), 'The key of a press kit is lowercase letters, digits and inner hyphens, 64 characters at most; "Bad" is not.'];
        yield 'name' => [static fn (): PressKit => new PressKit('k', str_repeat('n', PressKit::NAME_LENGTH + 1)), 'The name of a press kit has 200 characters at most.'];
        yield 'description' => [static fn (): PressKit => new PressKit('k', 'n', description: str_repeat('d', PressKit::DESCRIPTION_LENGTH + 1)), 'The description of a press kit has 10000 characters at most.'];
        yield 'history' => [static fn (): PressKit => new PressKit('k', 'n', history: str_repeat('d', PressKit::DESCRIPTION_LENGTH + 1)), 'The history of a press kit has 10000 characters at most.'];
        yield 'feature' => [static fn (): PressKit => new PressKit('k', 'n', features: [str_repeat('f', PressKit::FEATURE_LENGTH + 1)]), 'The feature has 300 characters at most.'];
        yield 'guidelines' => [static fn (): PressKit => new PressKit('k', 'n', logoGuidelines: str_repeat('g', PressKit::GUIDELINES_LENGTH + 1)), 'The rules of use of the logos has 5000 characters at most.'];
        yield 'award' => [static fn (): PressKit => new PressKit('k', 'n', awards: [str_repeat('a', PressKit::AWARD_LENGTH + 1)]), 'The award has 200 characters at most.'];
        yield 'contact' => [static fn (): PressKit => new PressKit('k', 'n', contactName: str_repeat('c', PressKit::CONTACT_LENGTH + 1)), 'The name of the press contact has 120 characters at most.'];
        yield 'email' => [static fn (): PressKit => new PressKit('k', 'n', contactEmail: 'nobody'), '"nobody" is not an email address.'];
        yield 'same release key' => [static fn (): PressKit => new PressKit('k', 'n', releases: [self::release('a'), self::release('b'), self::release('a')]), 'Two press releases of a kit have the same key.'];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('badKits')]
    public function testABadKitIsRefused(callable $build, string $message): void
    {
        $this->expectExceptionObject(InvalidPressKit::because($message));

        $build();
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function lists(): iterable
    {
        yield 'facts' => ['facts', ['label' => 'l', 'value' => 'v']];
        yield 'features' => ['features', 'f'];
        yield 'logos' => ['logos', ['medium' => Kits::LOGO, 'variant' => 'icon']];
        yield 'photos' => ['photos', ['medium' => Kits::PHOTO]];
        yield 'biographies' => ['biographies', ['name' => 'n', 'text' => 't']];
        yield 'quotes' => ['quotes', ['text' => 't', 'source' => 's']];
        yield 'awards' => ['awards', 'a'];
        yield 'links' => ['links', ['label' => 'l', 'url' => '/']];
    }

    #[DataProvider('lists')]
    public function testEachListHoldsAHundredItemsAtMost(string $list, mixed $item): void
    {
        $items = array_fill(0, PressKit::MAX_ITEMS, $item);
        $kit = PressKit::fromArray(['key' => 'k', 'name' => 'n', 'published' => false, $list => $items]);
        $written = $kit->toArray()[$list];
        self::assertIsArray($written);
        self::assertSame($items, array_map(static fn (mixed $read): mixed => \is_array($read) ? array_filter($read, static fn (mixed $value): bool => null !== $value) : $read, $written));

        $this->expectExceptionObject(InvalidPressKit::because(\sprintf('A press kit has 100 %s at most.', $list)));

        PressKit::fromArray(['key' => 'k', 'name' => 'n', 'published' => false, $list => [...$items, $item]]);
    }

    public function testAKitHoldsAHundredReleasesAtMost(): void
    {
        $releases = array_map(static fn (int $n): PressRelease => self::release('r'.$n), range(1, PressKit::MAX_ITEMS));
        self::assertCount(100, new PressKit('k', 'n', releases: $releases)->releases);

        $this->expectExceptionObject(InvalidPressKit::because('A press kit has 100 releases at most.'));

        new PressKit('k', 'n', releases: [...$releases, self::release('r0')]);
    }

    public function testAReleaseIsFoundByItsKey(): void
    {
        $kit = Kits::full();

        self::assertSame('Lantern is out', $kit->release('launch')?->title);
        self::assertSame('Lantern announced', $kit->release('announce')?->title);
        self::assertNull($kit->release('nothing'));
    }

    public function testTheMediaOfTheKitAreListedOnceInTheOrderOfThePage(): void
    {
        $kit = Kits::full();

        self::assertSame([Kits::LOGO, Kits::DARK_LOGO, Kits::PHOTO, Kits::PORTRAIT], $kit->media());
        self::assertTrue($kit->holds(Kits::PORTRAIT));
        self::assertTrue($kit->holds(Kits::PHOTO));
        self::assertFalse($kit->holds('0193a5b2-7c1d-7e8f-9a0b-1c2d3e4f5aff'));
    }

    public function testThePortraitOfTheSecondPersonIsListed(): void
    {
        $kit = new PressKit('k', 'n', biographies: [new Biography('a', 't'), new Biography('b', 't', portrait: Kits::PORTRAIT)]);

        self::assertSame([Kits::PORTRAIT], $kit->media());
    }

    public function testAPersonIsErasedFromTheBiographies(): void
    {
        $kit = Kits::full();
        $erased = $kit->withoutPerson(' ada LOVELACE ');

        self::assertSame(['Alan Turing'], array_map(static fn (Biography $biography): string => $biography->name, $erased->biographies));
        self::assertSame(array_diff_key($kit->toArray(), ['biographies' => true]), array_diff_key($erased->toArray(), ['biographies' => true]));
        self::assertSame([Kits::LOGO, Kits::DARK_LOGO, Kits::PHOTO], $erased->media());
        self::assertEquals($kit, $kit->withoutPerson('Nobody'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function badArrays(): iterable
    {
        $kit = ['key' => 'k', 'name' => 'n', 'published' => true];

        yield 'no key' => [['name' => 'n', 'published' => true], 'The value "key" is not text.'];
        yield 'name not text' => [['name' => 1] + $kit, 'The value "name" is not text.'];
        yield 'published not bool' => [['published' => 1] + $kit, 'The value "published" is not true or false.'];
        yield 'no published' => [['key' => 'k', 'name' => 'n'], 'The value "published" is not true or false.'];
        yield 'description not text' => [['description' => 1] + $kit, 'The value "description" is not text.'];
        yield 'facts not a list' => [['facts' => ['a' => []]] + $kit, 'The value "facts" is not a list.'];
        yield 'facts not an array' => [['facts' => 'x'] + $kit, 'The value "facts" is not a list.'];
        yield 'fact not an object' => [['facts' => ['x']] + $kit, 'An item of "facts" is not an object.'];
        yield 'feature not text' => [['features' => [1]] + $kit, 'An item of "features" is not text.'];
        yield 'awards not a list' => [['awards' => ['a' => 'b']] + $kit, 'The value "awards" is not a list.'];
        yield 'fact without value' => [['facts' => [['label' => 'l']]] + $kit, 'The value "value" is not text.'];
        yield 'logo variant' => [['logos' => [['medium' => Kits::LOGO, 'variant' => 'pink', 'label' => null]]] + $kit, 'The variant of a logo is light, dark, monochrome or icon.'];
        yield 'logo without variant' => [['logos' => [['medium' => Kits::LOGO]]] + $kit, 'The value "variant" is not text.'];
        yield 'photo medium' => [['photos' => [['medium' => 'x']]] + $kit, 'The medium of a photo is a lowercase UUID; "x" is not.'];
        yield 'release date' => [['releases' => [['key' => 'r', 'title' => 't', 'date' => '2026-12-08 14:00:00', 'body' => 'b']]] + $kit, 'The date of a press release is written 2026-12-26T00:00:00Z, or with its offset from UTC, 2026-12-26T00:00:00+01:00; "2026-12-08 14:00:00" is not.'];
        yield 'release embargo' => [['releases' => [['key' => 'r', 'title' => 't', 'date' => '2026-12-08T14:00:00Z', 'embargo' => '2026-02-30T00:00:00Z', 'body' => 'b']]] + $kit, 'The embargo of a press release is an instant in UTC written 2026-12-08T19:00:00Z; "2026-02-30T00:00:00Z" is not.'];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('badArrays')]
    public function testABadArrayIsRefused(array $values, string $message): void
    {
        $this->expectExceptionObject(InvalidPressKit::because($message));

        PressKit::fromArray($values);
    }

    private static function release(string $key): PressRelease
    {
        return new PressRelease($key, 't', new DateTimeImmutable('2026-01-01 00:00:00 UTC'), 'b');
    }

    public function testTheLanguageOfTheTextsIsATag(): void
    {
        foreach ([null, 'fr', 'fr-CA', 'zh-Hant-TW', 'es-419', 'gsw'] as $language) {
            $kit = new PressKit('k', 'n', language: $language);

            self::assertSame($language, $kit->language);
            self::assertSame($language, PressKit::fromArray($kit->toArray())->language);
        }

        foreach (['', 'FR', 'fr_CA', 'french', "fr\n", 'xfr-CAN'] as $language) {
            try {
                new PressKit('k', 'n', language: $language);
                self::fail($language.' was taken.');
            } catch (InvalidPressKit $refusal) {
                self::assertSame('The language of a press kit is a tag such as fr or fr-CA; "'.$language.'" is not.', $refusal->getMessage());
            }
        }
    }

    public function testAKitWithOtherReleasesKeepsTheRest(): void
    {
        $kit = Kits::full();
        $other = $kit->withReleases([$kit->releases[1]]);

        self::assertEquals([$kit->releases[1]], $other->releases);
        self::assertEquals(['releases' => []] + $kit->toArray(), $kit->withReleases([])->toArray());
    }
}
