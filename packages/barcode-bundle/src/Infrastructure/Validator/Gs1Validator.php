<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Infrastructure\Validator;

use Override;
use Phil\Barcode\Exception\BarcodeException;
use Phil\Barcode\Gs1\Element;
use Phil\Barcode\Gs1\ElementString;
use Phil\BarcodeBundle\Infrastructure\Validator\Attribute\Gs1;
use Stringable;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Checks `Gs1` by the library's reader of element strings; the reason it refuses a value is the violation's cause.
 */
final class Gs1Validator extends ConstraintValidator
{
    #[Override]
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Gs1) {
            throw new UnexpectedTypeException($constraint, Gs1::class);
        }

        if (null === $value || '' === $value) {
            return;
        }

        if (!\is_string($value) && !$value instanceof Stringable) {
            throw new UnexpectedValueException($value, 'string');
        }

        try {
            $elements = ElementString::parse((string) $value);
        } catch (BarcodeException $barcodeException) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ value }}', $this->formatValue((string) $value))
                ->setCode(Gs1::INVALID_ERROR)
                ->setCause($barcodeException)
                ->addViolation();

            return;
        }

        foreach ($constraint->required as $identifier) {
            if (!$elements->element($identifier) instanceof Element) {
                $this->context->buildViolation($constraint->missingMessage)
                    ->setParameter('{{ identifier }}', $identifier)
                    ->setCode(Gs1::MISSING_IDENTIFIER_ERROR)
                    ->addViolation();
            }
        }
    }
}
