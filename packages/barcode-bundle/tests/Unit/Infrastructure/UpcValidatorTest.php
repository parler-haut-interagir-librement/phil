<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Upc;
use Phil\BarcodeBundle\Infrastructure\Validator\UpcValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<UpcValidator>
 */
#[CoversClass(Upc::class)]
#[CoversClass(UpcValidator::class)]
final class UpcValidatorTest extends ConstraintValidatorTestCase
{
    #[Override]
    protected function createValidator(): UpcValidator
    {
        return new UpcValidator();
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function valid(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'a UPC-A' => ['036000291452'];
        yield 'a UPC-E' => ['04252614'];
        yield 'a UPC-E of number system 1' => ['11234562'];
    }

    #[DataProvider('valid')]
    public function testAValidValueRaisesNothing(mixed $value): void
    {
        $this->validate($value, new Upc());
        $this->assertNoViolation();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badFormat(): iterable
    {
        yield 'an EAN-13' => ['4006381333931'];
        yield 'a UPC-E of number system 2' => ['24252614'];
        yield 'eleven digits' => ['03600029145'];
        yield 'a line feed' => ["036000291452\n"];
        yield 'a UPC-E and a line feed' => ["04252614\n"];
    }

    #[DataProvider('badFormat')]
    public function testAValueOfTheWrongFormIsInvalid(string $value): void
    {
        $this->validate($value, new Upc());
        $this->buildViolation('This value is not a UPC.')->setParameter('{{ value }}', '"'.$value.'"')->setCode(Upc::INVALID_FORMAT_ERROR)->assertRaised();
    }

    public function testAUpcEMayBeRefused(): void
    {
        $this->validate('04252614', new Upc(allowUpcE: false, formatMessage: 'UPC-A only.'));
        $this->buildViolation('UPC-A only.')->setParameter('{{ value }}', '"04252614"')->setCode(Upc::INVALID_FORMAT_ERROR)->assertRaised();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badCheck(): iterable
    {
        yield 'a UPC-A' => ['036000291453'];
        yield 'a UPC-E' => ['04252615'];
    }

    #[DataProvider('badCheck')]
    public function testAWrongCheckDigitIsInvalid(string $value): void
    {
        $this->validate($value, new Upc(checksumMessage: 'Wrong.'));
        $this->buildViolation('Wrong.')->setParameter('{{ value }}', '"'.$value.'"')->setCode(Upc::CHECKSUM_FAILED_ERROR)->assertRaised();
    }

    public function testANonTextIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->validate(new stdClass(), new Upc());
    }

    public function testAnotherConstraintIsRefused(): void
    {
        $this->expectException(UnexpectedTypeException::class);
        $this->validate('1', new NotBlank());
    }

    public function testTheConstraint(): void
    {
        self::assertSame(['b'], new Upc(groups: ['b'])->groups);
        self::assertSame(Upc::PROPERTY_CONSTRAINT, new Upc()->getTargets());
        self::assertSame('CHECKSUM_FAILED_ERROR', Upc::getErrorName(Upc::CHECKSUM_FAILED_ERROR));
        self::assertSame('INVALID_FORMAT_ERROR', Upc::getErrorName(Upc::INVALID_FORMAT_ERROR));
    }

    public function testAStringableIsReadAsItsText(): void
    {
        $this->validate(new class {
            public function __toString(): string
            {
                return '036000291452';
            }
        }, new Upc());
        $this->assertNoViolation();
    }
}
