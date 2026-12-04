<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Infrastructure\Validator;

use Override;
use Phil\Barcode\CheckDigit;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gtin;
use Stringable;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Checks `Gtin`: the length first, then the check digit.
 */
final class GtinValidator extends ConstraintValidator
{
    #[Override]
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Gtin) {
            throw new UnexpectedTypeException($constraint, Gtin::class);
        }

        if (null === $value || '' === $value) {
            return;
        }

        if (!\is_string($value) && !$value instanceof Stringable) {
            throw new UnexpectedValueException($value, 'string');
        }

        $value = (string) $value;

        // A line feed the pattern lets through still counts in the length.
        if (1 !== preg_match('/^\d+$/', $value) || !\in_array(\strlen($value), $constraint->lengths, true)) {
            $this->context->buildViolation($constraint->formatMessage)
                ->setParameter('{{ value }}', $this->formatValue($value))
                ->setParameter('{{ lengths }}', implode(', ', $constraint->lengths))
                ->setCode(Gtin::INVALID_FORMAT_ERROR)
                ->addViolation();

            return;
        }

        if (!CheckDigit::isValidGs1($value)) {
            $this->context->buildViolation($constraint->checksumMessage)
                ->setParameter('{{ value }}', $this->formatValue($value))
                ->setCode(Gtin::CHECKSUM_FAILED_ERROR)
                ->addViolation();
        }
    }
}
