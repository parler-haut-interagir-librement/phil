<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Infrastructure\Validator;

use Override;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Code128;
use Stringable;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Checks `Code128`: the characters first, then the length.
 */
final class Code128Validator extends ConstraintValidator
{
    #[Override]
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Code128) {
            throw new UnexpectedTypeException($constraint, Code128::class);
        }

        if (null === $value || '' === $value) {
            return;
        }

        if (!\is_string($value) && !$value instanceof Stringable) {
            throw new UnexpectedValueException($value, 'string');
        }

        $value = (string) $value;

        // A line feed is a character of ASCII too: no pattern flag spares the last one.
        if (1 !== preg_match('/^[\x00-\x7F]+$/', $value)) {
            $this->context->buildViolation($constraint->charactersMessage)
                ->setParameter('{{ value }}', $this->formatValue($value))
                ->setCode(Code128::INVALID_CHARACTERS_ERROR)
                ->addViolation();

            return;
        }

        if (\strlen($value) > $constraint->maxLength) {
            $this->context->buildViolation($constraint->lengthMessage)
                ->setParameter('{{ value }}', $this->formatValue($value))
                ->setParameter('{{ limit }}', (string) $constraint->maxLength)
                ->setPlural($constraint->maxLength)
                ->setCode(Code128::TOO_LONG_ERROR)
                ->addViolation();
        }
    }
}
