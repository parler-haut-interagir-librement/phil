<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\PressKitBundle\Domain\Biography;
use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;
use Phil\PressKitBundle\Domain\Fact;
use Phil\PressKitBundle\Domain\Link;
use Phil\PressKitBundle\Domain\Logo;
use Phil\PressKitBundle\Domain\LogoVariant;
use Phil\PressKitBundle\Domain\Photo;
use Phil\PressKitBundle\Domain\PressRelease;
use Phil\PressKitBundle\Domain\Quote;
use Phil\PressKitBundle\Domain\Text;
use Phil\PressKitBundle\Domain\Values;
use Phil\PressKitBundle\Tests\Unit\Fixture\Kits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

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
final class PartsTest extends TestCase
{
    public function testThePartsTrimTheirTexts(): void
    {
        self::assertSame(['label' => 'Price', 'value' => '20 $'], new Fact(' Price ', ' 20 $ ')->toArray());
        self::assertSame(['medium' => Kits::PHOTO, 'caption' => null], new Photo(Kits::PHOTO, '  ')->toArray());
        self::assertSame(['name' => 'Ada', 'role' => null, 'text' => "a\nb", 'portrait' => null], new Biography(' Ada ', "a\r\nb", ' ')->toArray());
        self::assertSame(['text' => 'Good.', 'source' => 'Paper', 'url' => '/press'], new Quote(' Good. ', ' Paper ', ' /press ')->toArray());
        self::assertSame(['label' => 'Site', 'url' => 'https://example.com'], new Link(' Site ', ' https://example.com ')->toArray());
        self::assertSame(['medium' => Kits::LOGO, 'variant' => 'monochrome', 'label' => null], Logo::fromArray(['medium' => Kits::LOGO, 'variant' => 'monochrome', 'label' => null])->toArray());
    }

    /**
     * @return iterable<string, array{callable(): mixed, string}>
     */
    public static function badParts(): iterable
    {
        yield 'fact label' => [static fn (): Fact => new Fact(str_repeat('l', Fact::LABEL_LENGTH + 1), 'v'), 'The label of a fact has 80 characters at most.'];
        yield 'fact value' => [static fn (): Fact => new Fact('l', str_repeat('v', Fact::VALUE_LENGTH + 1)), 'The value of a fact has 500 characters at most.'];
        yield 'logo medium' => [static fn (): Logo => new Logo('x', LogoVariant::Light), 'The medium of a logo is a lowercase UUID; "x" is not.'];
        yield 'photo caption' => [static fn (): Photo => new Photo(Kits::PHOTO, str_repeat('c', Photo::CAPTION_LENGTH + 1)), 'The caption of a photo has 300 characters at most.'];
        yield 'biography name' => [static fn (): Biography => new Biography(str_repeat('n', Biography::NAME_LENGTH + 1), 't'), 'The name of a biography has 120 characters at most.'];
        yield 'biography text' => [static fn (): Biography => new Biography('n', str_repeat('t', Biography::TEXT_LENGTH + 1)), 'The text of a biography has 5000 characters at most.'];
        yield 'biography role' => [static fn (): Biography => new Biography('n', 't', str_repeat('r', Biography::ROLE_LENGTH + 1)), 'The role of a biography has 120 characters at most.'];
        yield 'biography portrait' => [static fn (): Biography => new Biography('n', 't', portrait: 'x'), 'The medium of a portrait is a lowercase UUID; "x" is not.'];
        yield 'release key' => [static fn (): PressRelease => new PressRelease('K', 't', new DateTimeImmutable(), 'b'), 'The key of a press release is lowercase letters, digits and inner hyphens, 64 characters at most; "K" is not.'];
        yield 'release title' => [static fn (): PressRelease => new PressRelease('k', str_repeat('t', PressRelease::TITLE_LENGTH + 1), new DateTimeImmutable(), 'b'), 'The title of a press release has 200 characters at most.'];
        yield 'release body' => [static fn (): PressRelease => new PressRelease('k', 't', new DateTimeImmutable(), str_repeat('b', PressRelease::BODY_LENGTH + 1)), 'The text of a press release has 50000 characters at most.'];
        yield 'release dateline' => [static fn (): PressRelease => new PressRelease('k', 't', new DateTimeImmutable(), 'b', dateline: str_repeat('d', PressRelease::DATELINE_LENGTH + 1)), 'The dateline of a press release has 120 characters at most.'];
        yield 'release summary' => [static fn (): PressRelease => new PressRelease('k', 't', new DateTimeImmutable(), 'b', summary: str_repeat('s', PressRelease::SUMMARY_LENGTH + 1)), 'The summary of a press release has 500 characters at most.'];
        yield 'quote text' => [static fn (): Quote => new Quote(str_repeat('t', Quote::TEXT_LENGTH + 1), 's'), 'The text of a quote has 1000 characters at most.'];
        yield 'quote source' => [static fn (): Quote => new Quote('t', str_repeat('s', Quote::SOURCE_LENGTH + 1)), 'The source of a quote has 200 characters at most.'];
        yield 'quote url' => [static fn (): Quote => new Quote('t', 's', 'http://example.com'), 'The address of a quote is an HTTPS address or a path of the site, without spaces.'];
        yield 'link label' => [static fn (): Link => new Link(str_repeat('l', Link::LABEL_LENGTH + 1), '/'), 'The label of a link has 120 characters at most.'];
        yield 'link url' => [static fn (): Link => new Link('l', 'example.com'), 'The address of a link is an HTTPS address or a path of the site, without spaces.'];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('badParts')]
    public function testABadPartIsRefused(callable $build, string $message): void
    {
        $this->expectExceptionObject(InvalidPressKit::because($message));

        $build();
    }

    public function testTheLongestPartsAreKept(): void
    {
        self::assertSame(Fact::VALUE_LENGTH, mb_strlen(new Fact(str_repeat('é', Fact::LABEL_LENGTH), str_repeat('é', Fact::VALUE_LENGTH))->value));
        self::assertSame(PressRelease::BODY_LENGTH, mb_strlen(new PressRelease('k', str_repeat('t', PressRelease::TITLE_LENGTH), new DateTimeImmutable(), str_repeat('b', PressRelease::BODY_LENGTH), dateline: str_repeat('d', PressRelease::DATELINE_LENGTH), summary: str_repeat('s', PressRelease::SUMMARY_LENGTH))->body));
        self::assertSame(Biography::TEXT_LENGTH, mb_strlen(new Biography(str_repeat('n', Biography::NAME_LENGTH), str_repeat('t', Biography::TEXT_LENGTH), str_repeat('r', Biography::ROLE_LENGTH))->text));
        self::assertSame(Quote::TEXT_LENGTH, mb_strlen(new Quote(str_repeat('t', Quote::TEXT_LENGTH), str_repeat('s', Quote::SOURCE_LENGTH))->text));
        self::assertSame(Photo::CAPTION_LENGTH, mb_strlen((string) new Photo(Kits::PHOTO, str_repeat('c', Photo::CAPTION_LENGTH))->caption));
        self::assertSame(Link::LABEL_LENGTH, mb_strlen(new Link(str_repeat('l', Link::LABEL_LENGTH), '/')->label));
    }

    public function testAReleaseKeepsItsDateWithItsOffsetAndItsEmbargoInUtcToTheSecond(): void
    {
        $release = new PressRelease('k', 't', new DateTimeImmutable('2026-12-08 09:00:00.75', new DateTimeZone('America/Toronto')), 'b', new DateTimeImmutable('2026-12-08 08:30:00', new DateTimeZone('America/Toronto')));

        self::assertSame('2026-12-08T09:00:00-05:00', $release->toArray()['date']);
        self::assertSame('2026-12-08T13:30:00Z', $release->toArray()['embargo']);
        self::assertSame('2026-12-08T14:00:00Z', new PressRelease('k', 't', new DateTimeImmutable('2026-12-08 14:00:00 UTC'), 'b')->toArray()['date']);
        self::assertEquals($release, PressRelease::fromArray($release->toArray()));
    }

    public function testAReleaseIsOutOnceItsEmbargoHasPassed(): void
    {
        $embargo = new DateTimeImmutable('2026-12-08 14:00:00 UTC');
        $release = new PressRelease('k', 't', $embargo, 'b', $embargo);

        self::assertFalse($release->isOut($embargo->modify('-1 second')));
        self::assertTrue($release->isOut($embargo));
        self::assertTrue($release->isOut($embargo->modify('+1 day')));
        self::assertTrue(new PressRelease('k', 't', $embargo, 'b')->isOut($embargo->modify('-1 year')));
    }

    public function testAnInstantIsReadOnlyInItsOwnForm(): void
    {
        self::assertEquals(new DateTimeImmutable('2026-12-08 14:00:00 UTC'), Values::instant('2026-12-08T14:00:00Z', 'date'));

        $this->expectExceptionObject(InvalidPressKit::because('The date is an instant in UTC written 2026-12-08T19:00:00Z; "2026-12-08T14:00:00Z " is not.'));

        Values::instant('2026-12-08T14:00:00Z ', 'date');
    }

    public function testADateIsReadOnlyInItsOwnForm(): void
    {
        foreach (['2026-12-26', '2026-12-26T00:00:00', '2026-12-26T00:00:00+0100', '2026-02-30T00:00:00Z'] as $value) {
            try {
                Values::dated($value, 'date of a press release');
                self::fail($value.' was read.');
            } catch (InvalidPressKit $refusal) {
                self::assertSame('The date of a press release is written 2026-12-26T00:00:00Z, or with its offset from UTC, 2026-12-26T00:00:00+01:00; "'.$value.'" is not.', $refusal->getMessage());
            }
        }
    }

    public function testTheLabelOfALogoIsOptional(): void
    {
        $logo = new Logo(Kits::LOGO, LogoVariant::Dark, ' SVG ');

        self::assertSame('SVG', $logo->label);
        self::assertSame(['medium' => Kits::LOGO, 'variant' => 'dark', 'label' => 'SVG'], $logo->toArray());
        self::assertEquals($logo, Logo::fromArray($logo->toArray()));
        self::assertNull(Logo::fromArray(['medium' => Kits::LOGO, 'variant' => 'dark'])->label);
        self::assertSame(Logo::LABEL_LENGTH, mb_strlen((string) new Logo(Kits::LOGO, LogoVariant::Dark, str_repeat('é', Logo::LABEL_LENGTH))->label));

        $this->expectException(InvalidPressKit::class);
        $this->expectExceptionMessageMatches('/label of a logo/');

        new Logo(Kits::LOGO, LogoVariant::Dark, str_repeat('é', Logo::LABEL_LENGTH + 1));
    }

    public function testAnInstantWithoutTimeIsRefused(): void
    {
        $this->expectExceptionObject(InvalidPressKit::because('The date is an instant in UTC written 2026-12-08T19:00:00Z; "2026-12-08" is not.'));

        Values::instant('2026-12-08', 'date');
    }

    public function testTheVariantsOfALogo(): void
    {
        self::assertSame(['light', 'dark', 'monochrome', 'icon'], array_map(static fn (LogoVariant $variant): string => $variant->value, LogoVariant::cases()));
    }
}
