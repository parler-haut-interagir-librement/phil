<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gs1;
use Phil\BarcodeBundle\Infrastructure\Validator\Gs1Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<Gs1Validator>
 */
#[CoversClass(Gs1::class)]
#[CoversClass(Gs1Validator::class)]
final class Gs1ValidatorTest extends ConstraintValidatorTestCase
{
    #[Override]
    protected function createValidator(): Gs1Validator
    {
        return new Gs1Validator();
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function valid(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'a legend' => ['(01)09506000134352(17)261231'];
        yield 'data' => ['0109506000134352'."10A\x1D17261231"];
    }

    #[DataProvider('valid')]
    public function testAValidValueRaisesNothing(mixed $value): void
    {
        $this->validate($value, new Gs1(['01']));
        $this->assertNoViolation();
    }

    public function testAnInvalidElementStringCarriesTheReason(): void
    {
        $this->validate('(17)261331', new Gs1(message: 'Not GS1.'));
        $this->buildViolation('Not GS1.')
            ->setParameter('{{ value }}', '"(17)261331"')
            ->setCode(Gs1::INVALID_ERROR)
            ->setCause($this->context->getViolations()->get(0)->getCause())
            ->assertRaised();
        self::assertInstanceOf(InvalidBarcode::class, $this->context->getViolations()->get(0)->getCause());
    }

    public function testEachMissingIdentifierIsTold(): void
    {
        $this->validate('(10)A', new Gs1(['01', '10', '17'], missingMessage: 'No ({{ identifier }}).'));
        $this->buildViolation('No ({{ identifier }}).')
            ->setParameter('{{ identifier }}', '01')
            ->setCode(Gs1::MISSING_IDENTIFIER_ERROR)
            ->buildNextViolation('No ({{ identifier }}).')
            ->setParameter('{{ identifier }}', '17')
            ->setCode(Gs1::MISSING_IDENTIFIER_ERROR)
            ->assertRaised();
    }

    public function testANonTextIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->validate(new stdClass(), new Gs1());
    }

    public function testAnotherConstraintIsRefused(): void
    {
        $this->expectException(UnexpectedTypeException::class);
        $this->validate('1', new NotBlank());
    }

    public function testTheConstraint(): void
    {
        self::assertSame(['d'], new Gs1(groups: ['d'])->groups);
        self::assertSame([], new Gs1()->required);
        self::assertSame(Gs1::PROPERTY_CONSTRAINT, new Gs1()->getTargets());
        self::assertSame('INVALID_ERROR', Gs1::getErrorName(Gs1::INVALID_ERROR));
        self::assertSame('MISSING_IDENTIFIER_ERROR', Gs1::getErrorName(Gs1::MISSING_IDENTIFIER_ERROR));
    }

    public function testAnInvalidElementStringIsToldOnce(): void
    {
        $this->validate('(17)261331', new Gs1(['01'], message: 'Not GS1.'));

        self::assertCount(1, $this->context->getViolations());
    }
}
