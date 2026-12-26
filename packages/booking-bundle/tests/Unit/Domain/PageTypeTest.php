<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Domain;

use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\BookingBundle\Domain\ValueObject\CancellationPolicy;
use Phil\BookingBundle\Domain\ValueObject\PageType;
use Phil\BookingBundle\Tests\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PageType::class)]
final class PageTypeTest extends TestCase
{
    public function testItsNameIsItsLabelOrItsIdentifier(): void
    {
        self::assertSame('Consultation', new PageType($this->type(), 'Consultation')->name());
        self::assertSame('consultation', new PageType($this->type())->name());
        self::assertTrue(new PageType($this->type())->cancellable);
        self::assertFalse(new PageType($this->type())->private);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function identifiers(): iterable
    {
        yield 'one character' => ['a', true];
        yield '64 characters' => [str_repeat('a', 64), true];
        yield 'a hyphen and an underscore' => ['Premier-essai_2', true];
        yield '65 characters' => [str_repeat('a', 65), false];
        yield 'a hyphen first' => ['-a', false];
        yield 'a slash' => ['a/b', false];
        yield 'a line after it' => ["a\n", false];
        yield 'an accent' => ['é', false];
    }

    #[DataProvider('identifiers')]
    public function testItsIdentifierIsPartOfAnAddress(string $id, bool $taken): void
    {
        if (!$taken) {
            $this->expectExceptionObject(InvalidDefinition::because('The appointment type "'.$id.'" has a page: its identifier has from 1 to 64 letters, digits, "-" and "_".'));
        }

        self::assertSame($id, new PageType($this->type($id))->name());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function addresses(): iterable
    {
        yield 'https' => ['https://example.org/next?a=b', true];
        yield 'http' => ['http://example.org', true];
        yield 'a path' => ['/next', true];
        yield 'the root' => ['/', true];
        yield 'a script' => ['javascript:alert(1)', false];
        yield 'a host without a scheme' => ['//example.org', false];
        yield 'the same with a backslash' => ['/\example.org', false];
        yield 'a relative path' => ['next', false];
        yield 'a space' => ['/a b', false];
        yield 'a line after it' => ["/a\n", false];
        yield 'text before it' => ['x https://example.org', false];
        yield 'nothing' => ['', false];
    }

    #[DataProvider('addresses')]
    public function testItContinuesToAnAddressOfTheWeb(string $address, bool $taken): void
    {
        if (!$taken) {
            $this->expectExceptionObject(InvalidDefinition::because('The page continues to an http or https address, or to a path of the application.'));
        }

        self::assertSame($address, new PageType($this->type(), continueUrl: $address)->continueUrl);
    }

    public function testADepositIsAboveZero(): void
    {
        self::assertEquals(World::dollars('0.01'), new PageType($this->type(), deposit: World::dollars('0.01'))->deposit);

        $this->expectExceptionObject(InvalidDefinition::because('A deposit is above zero, not 0.00.'));
        new PageType($this->type(), deposit: World::dollars('0.00'));
    }

    /**
     * @return iterable<string, array{CancellationPolicy}>
     */
    public static function policiesWithAFee(): iterable
    {
        yield 'a late fee' => [new CancellationPolicy(lateCancellationFee: World::dollars('5.00'))];
        yield 'a no-show fee' => [new CancellationPolicy(noShowFee: World::dollars('5.00'))];
    }

    #[DataProvider('policiesWithAFee')]
    public function testADepositStandsForTheFees(CancellationPolicy $policy): void
    {
        $type = new AppointmentType('consultation', 'anne', [30], $policy);
        self::assertSame($type, new PageType($type)->type);

        $this->expectExceptionObject(InvalidDefinition::because('The appointment type "consultation" takes a deposit, which stands for its late and no-show fees: it declares none.'));
        new PageType($type, deposit: World::dollars('5.00'));
    }

    private function type(string $id = 'consultation'): AppointmentType
    {
        return new AppointmentType($id, 'anne', [30]);
    }
}
