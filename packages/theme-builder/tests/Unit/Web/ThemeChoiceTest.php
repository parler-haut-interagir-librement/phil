<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit\Web;

use Phil\ThemeBuilder\ContrastTarget;
use Phil\ThemeBuilder\Web\ThemeChoice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(ThemeChoice::class)]
final class ThemeChoiceTest extends TestCase
{
    public function testAnAddressWithoutAChoiceIsTheColourOfTheSite(): void
    {
        $choice = $this->read([]);

        self::assertSame('#123456', $choice->brand);
        self::assertNull($choice->accent);
        self::assertSame(ContrastTarget::AA, $choice->target);
        self::assertSame(['brand' => '#123456', 'contrast' => 'AA'], $choice->query());
        self::assertSame('#123456', $this->read(['brand' => '  '])->brand);
    }

    public function testAChoiceIsItsOwnAddress(): void
    {
        $query = ['brand' => 'oklch(0.5 0.1 250)', 'contrast' => 'AAA', 'with_accent' => '1', 'accent' => '#7a3e9d'];
        $choice = $this->read($query);

        self::assertSame('oklch(0.5 0.1 250)', $choice->brand);
        self::assertSame('#7a3e9d', $choice->accent);
        self::assertSame(ContrastTarget::AAA, $choice->target);
        self::assertSame($query, $choice->query());
    }

    public function testTheSecondColourCountsWhenItsBoxIsChecked(): void
    {
        $choice = $this->read(['accent' => '#ff0000']);

        self::assertNull($choice->accent);
        self::assertSame('#7a3e9d', $choice->shownAccent());
        self::assertNull($this->read(['accent' => ' ', 'with_accent' => '1'])->accent);
        self::assertSame('#ff0000', $this->read(['accent' => '#ff0000', 'with_accent' => '1'])->shownAccent());
    }

    public function testAnUnknownContrastIsTheLeastOne(): void
    {
        self::assertSame(ContrastTarget::AA, $this->read(['contrast' => 'A'])->target);
    }

    public function testATextIsTrimmedCutAndMadeReadable(): void
    {
        self::assertSame('#fff', $this->read(['brand' => ' #fff '])->brand);
        self::assertSame(str_repeat('é', 64), $this->read(['brand' => str_repeat('é', 65)])->brand);
        self::assertSame('?a', $this->read(['brand' => "\xffa"])->brand);
    }

    public function testAListIsABadRequest(): void
    {
        $this->expectException(BadRequestException::class);

        $this->read(['brand' => ['#fff']]);
    }

    public function testTheWellsShowTheColoursOfTheChoice(): void
    {
        self::assertSame(['brand' => '#ff0000', 'accent' => '#7a3e9d'], new ThemeChoice('oklch(0.6280 0.2577 29.23)')->wells());
        self::assertSame(['brand' => '#000000', 'accent' => '#ffffff'], new ThemeChoice('nope', '#fff')->wells());
        self::assertSame('#000000', new ThemeChoice('#12345678')->wells()['brand']);
        self::assertSame('#000000', new ThemeChoice('x#123456')->wells()['brand']);
    }

    /**
     * Rounded to the digits of the theme, this colour came back as `#d8f003`: without a script, the well moved it a
     * little at each submission.
     */
    public function testAWellKeepsTheColourItGave(): void
    {
        self::assertSame('#d8f004', new ThemeChoice('#D8F004')->wells()['brand']);
        self::assertSame('#1a5fb4', new ThemeChoice("#1a5fb4\n")->wells()['brand']);
    }

    /**
     * @param array<string, mixed> $query
     */
    private function read(array $query): ThemeChoice
    {
        return ThemeChoice::fromRequest(new Request($query), '#123456');
    }
}
