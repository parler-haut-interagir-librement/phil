<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Code128;
use Phil\BarcodeBundle\Infrastructure\Validator\Code128Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Exception\InvalidArgumentException;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<Code128Validator>
 */
#[CoversClass(Code128::class)]
#[CoversClass(Code128Validator::class)]
final class Code128ValidatorTest extends ConstraintValidatorTestCase
{
    #[Override]
    protected function createValidator(): Code128Validator
    {
        return new Code128Validator();
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function valid(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'text' => ['PHIL-42'];
        yield 'control characters' => ["A\tB\x1D"];
        yield '128 characters' => [str_repeat('A', 128)];
    }

    #[DataProvider('valid')]
    public function testAValidValueRaisesNothing(mixed $value): void
    {
        $this->validate($value, new Code128());
        $this->assertNoViolation();
    }

    public function testCharactersBeyondAsciiAreInvalid(): void
    {
        $this->validate('café', new Code128(charactersMessage: 'ASCII.'));
        $this->buildViolation('ASCII.')->setParameter('{{ value }}', '"café"')->setCode(Code128::INVALID_CHARACTERS_ERROR)->assertRaised();
    }

    public function testATextTooLongIsInvalid(): void
    {
        $this->validate('ABCD', new Code128(maxLength: 3, lengthMessage: 'At most {{ limit }}.'));
        $this->buildViolation('At most {{ limit }}.')
            ->setParameter('{{ value }}', '"ABCD"')
            ->setParameter('{{ limit }}', '3')
            ->setPlural(3)
            ->setCode(Code128::TOO_LONG_ERROR)
            ->assertRaised();
    }

    public function testTheLimitIsAllowed(): void
    {
        $this->validate('ABC', new Code128(maxLength: 3));
        $this->assertNoViolation();
    }

    public function testTheMostCharactersAreBounded(): void
    {
        self::assertSame(1, new Code128(maxLength: 1)->maxLength);

        foreach ([0, 129] as $limit) {
            try {
                new Code128(maxLength: $limit);
                self::fail($limit.' was accepted.');
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('from 1 to 128; got '.$limit, $e->getMessage());
            }
        }
    }

    public function testANonTextIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->validate(new stdClass(), new Code128());
    }

    public function testAnotherConstraintIsRefused(): void
    {
        $this->expectException(UnexpectedTypeException::class);
        $this->validate('1', new NotBlank());
    }

    public function testTheConstraint(): void
    {
        self::assertSame(['c'], new Code128(groups: ['c'])->groups);
        self::assertSame(Code128::PROPERTY_CONSTRAINT, new Code128()->getTargets());
        self::assertSame('TOO_LONG_ERROR', Code128::getErrorName(Code128::TOO_LONG_ERROR));
        self::assertSame('INVALID_CHARACTERS_ERROR', Code128::getErrorName(Code128::INVALID_CHARACTERS_ERROR));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notAscii(): iterable
    {
        yield 'first' => ["\u{e9}A"];
        yield 'last' => ["A\u{e9}"];
    }

    #[DataProvider('notAscii')]
    public function testEveryCharacterIsAscii(string $value): void
    {
        $this->validate($value, new Code128(maxLength: 1, charactersMessage: 'ASCII.'));
        $this->buildViolation('ASCII.')->setParameter('{{ value }}', '"'.$value.'"')->setCode(Code128::INVALID_CHARACTERS_ERROR)->assertRaised();
    }

    public function testAStringableIsReadAsItsText(): void
    {
        $this->validate(new class {
            public function __toString(): string
            {
                return 'PHIL-42';
            }
        }, new Code128());
        $this->assertNoViolation();
    }
}
