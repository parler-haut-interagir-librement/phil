<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Infrastructure\Validator;

use Override;
use Phil\Barcode\CheckDigit;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\UpcE;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Upc;
use Stringable;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Checks `Upc`: the form first, then the check digit, the UPC-A's for a UPC-E.
 */
final class UpcValidator extends ConstraintValidator
{
    #[Override]
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Upc) {
            throw new UnexpectedTypeException($constraint, Upc::class);
        }

        if (null === $value || '' === $value) {
            return;
        }

        if (!\is_string($value) && !$value instanceof Stringable) {
            throw new UnexpectedValueException($value, 'string');
        }

        $value = (string) $value;
        $upcE = $constraint->allowUpcE && 1 === preg_match('/^[01]\d{7}$/D', $value);

        if (!$upcE && 1 !== preg_match('/^\d{12}$/D', $value)) {
            $this->violation($constraint->formatMessage, $value, Upc::INVALID_FORMAT_ERROR);

            return;
        }

        if ($upcE ? !$this->isUpcE($value) : !CheckDigit::isValidGs1($value)) {
            $this->violation($constraint->checksumMessage, $value, Upc::CHECKSUM_FAILED_ERROR);
        }
    }

    private function isUpcE(string $value): bool
    {
        try {
            UpcE::expand($value);

            return true;
        } catch (InvalidBarcode) {
            return false;
        }
    }

    private function violation(string $message, string $value, string $code): void
    {
        $this->context->buildViolation($message)->setParameter('{{ value }}', $this->formatValue($value))->setCode($code)->addViolation();
    }
}
