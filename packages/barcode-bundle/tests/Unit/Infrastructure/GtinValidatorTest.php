<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gtin;
use Phil\BarcodeBundle\Infrastructure\Validator\GtinValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<GtinValidator>
 */
#[CoversClass(Gtin::class)]
#[CoversClass(GtinValidator::class)]
final class GtinValidatorTest extends ConstraintValidatorTestCase
{
    #[Override]
    protected function createValidator(): GtinValidator
    {
        return new GtinValidator();
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function valid(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'GTIN-8' => ['96385074'];
        yield 'GTIN-12' => ['036000291452'];
        yield 'GTIN-13' => ['4006381333931'];
        yield 'GTIN-14' => ['10614141000019'];
        yield 'a Stringable' => [new class {
            public function __toString(): string
            {
                return '4006381333931';
            }
        }];
    }

    #[DataProvider('valid')]
    public function testAValidValueRaisesNothing(mixed $value): void
    {
        $this->validate($value, new Gtin());
        $this->assertNoViolation();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badFormat(): iterable
    {
        yield 'eleven digits' => ['03600029145'];
        yield 'a letter' => ['400638133393A'];
        yield 'a space' => ['4006381 333931'];
        yield 'a line feed' => ["96385074\n"];
    }

    #[DataProvider('badFormat')]
    public function testAValueOfTheWrongFormIsInvalid(string $value): void
    {
        $this->validate($value, new Gtin());
        $this->buildViolation('This value is not a GTIN of {{ lengths }} digits.')
            ->setParameter('{{ value }}', '"'.$value.'"')
            ->setParameter('{{ lengths }}', '8, 12, 13, 14')
            ->setCode(Gtin::INVALID_FORMAT_ERROR)
            ->assertRaised();
    }

    public function testTheLengthsAllowed(): void
    {
        $this->validate('96385074', new Gtin(lengths: [13], formatMessage: 'Thirteen: {{ lengths }}.'));
        $this->buildViolation('Thirteen: {{ lengths }}.')
            ->setParameter('{{ value }}', '"96385074"')
            ->setParameter('{{ lengths }}', '13')
            ->setCode(Gtin::INVALID_FORMAT_ERROR)
            ->assertRaised();
    }

    public function testAWrongCheckDigitIsInvalid(): void
    {
        $this->validate('4006381333932', new Gtin(checksumMessage: 'Wrong.'));
        $this->buildViolation('Wrong.')
            ->setParameter('{{ value }}', '"4006381333932"')
            ->setCode(Gtin::CHECKSUM_FAILED_ERROR)
            ->assertRaised();
    }

    public function testANonTextIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->validate(new stdClass(), new Gtin());
    }

    public function testAnotherConstraintIsRefused(): void
    {
        $this->expectException(UnexpectedTypeException::class);
        $this->validate('1', new NotBlank());
    }

    public function testTheConstraint(): void
    {
        $constraint = new Gtin(groups: ['a']);

        self::assertSame(['a'], $constraint->groups);
        self::assertSame(Gtin::PROPERTY_CONSTRAINT, $constraint->getTargets());
        self::assertSame('CHECKSUM_FAILED_ERROR', Gtin::getErrorName(Gtin::CHECKSUM_FAILED_ERROR));
        self::assertSame('INVALID_FORMAT_ERROR', Gtin::getErrorName(Gtin::INVALID_FORMAT_ERROR));
    }
}
