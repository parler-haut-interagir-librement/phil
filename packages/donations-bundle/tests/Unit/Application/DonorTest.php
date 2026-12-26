<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Application;

use Closure;
use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Donor::class)]
final class DonorTest extends TestCase
{
    use AssertsRefusal;

    public function testADonor(): void
    {
        $donor = new Donor('ada@example.org', 'Ada Lovelace', 'fr-CA', ['12 Main Street', 'Montréal QC  H2X 1Y4']);

        self::assertSame(['ada@example.org', 'Ada Lovelace', 'fr_CA', ['12 Main Street', 'Montréal QC  H2X 1Y4']], [$donor->email, $donor->name, $donor->locale, $donor->address]);
    }

    public function testNothingIsRequired(): void
    {
        $donor = new Donor();

        self::assertSame([null, null, null, []], [$donor->email, $donor->name, $donor->locale, $donor->address]);
    }

    public function testTheLimits(): void
    {
        $donor = new Donor(self::address(61), str_repeat('é', 200), 'fil_Latn', array_fill(0, 10, str_repeat('é', 200)));

        self::assertSame(254, \strlen((string) $donor->email));
        self::assertCount(10, $donor->address);
    }

    /**
     * @param Closure(): Donor $make
     */
    #[DataProvider('refused')]
    public function testRefused(Closure $make, string $message): void
    {
        self::assertRefused($make, $message);
    }

    /**
     * @return iterable<string, array{Closure(): Donor, string}>
     */
    public static function refused(): iterable
    {
        yield 'no address' => [static fn (): Donor => new Donor('ada'), 'The address of a donor is an e-mail address of 254 characters at most.'];
        yield 'an address too long' => [static fn (): Donor => new Donor(self::address(62)), 'The address of a donor'];
        yield 'a header in an address' => [static fn (): Donor => new Donor("ada@example.org\nBcc: eve@example.org"), 'The address of a donor'];
        yield 'eleven lines' => [static fn (): Donor => new Donor(address: array_fill(0, 11, 'x')), 'The postal address of a donor has ten lines at most.'];
        yield 'a header in a name' => [static fn (): Donor => new Donor(name: "Ada\nBcc: eve@example.org"), 'The name of a donor and each line of their address are 1 to 200 characters on one line.'];
        yield 'a line end after a name' => [static fn (): Donor => new Donor(name: "Ada\n"), 'The name of a donor'];
        yield 'a blank name' => [static fn (): Donor => new Donor(name: ' '), 'The name of a donor'];
        yield 'a name too long' => [static fn (): Donor => new Donor(name: str_repeat('é', 201)), 'The name of a donor'];
        yield 'an empty line' => [static fn (): Donor => new Donor(name: 'Ada', address: ['12 Main Street', '']), 'each line of their address'];
        yield 'two lines in one' => [static fn (): Donor => new Donor(address: ["12 Main\nMontréal"]), 'each line of their address'];
        yield 'a path as a locale' => [static fn (): Donor => new Donor(locale: '../x'), 'The locale of a donor is a language code, then optionally a region, as fr_CA.'];
        yield 'a line end after a locale' => [static fn (): Donor => new Donor(locale: "fr\n"), 'The locale'];
        yield 'text before a locale' => [static fn (): Donor => new Donor(locale: '/fr'), 'The locale'];
    }

    private static function address(int $last): string
    {
        return str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', $last);
    }
}
