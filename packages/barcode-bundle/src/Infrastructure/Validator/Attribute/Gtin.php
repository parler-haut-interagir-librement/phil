<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Infrastructure\Validator\Attribute;

use Attribute;
use Override;
use Phil\BarcodeBundle\Infrastructure\Validator\GtinValidator;
use Symfony\Component\Validator\Constraint;

/**
 * A Global Trade Item Number of one of the lengths allowed — GTIN-8, GTIN-12, GTIN-13, GTIN-14 — with its check
 * digit. Spaces and hyphens are not allowed: normalise the value before.
 *
 * Null and the empty string are valid: add `NotBlank` to require a value. For an ISBN, use Symfony's `Isbn`.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Gtin extends Constraint
{
    public const string INVALID_FORMAT_ERROR = '4c3a5f1e-0b7d-4c55-9f0e-6a1b2d3c4e01';

    public const string CHECKSUM_FAILED_ERROR = '4c3a5f1e-0b7d-4c55-9f0e-6a1b2d3c4e02';

    protected const array ERROR_NAMES = [
        self::INVALID_FORMAT_ERROR => 'INVALID_FORMAT_ERROR',
        self::CHECKSUM_FAILED_ERROR => 'CHECKSUM_FAILED_ERROR',
    ];

    /**
     * @param list<int>         $lengths the lengths allowed, among 8, 12, 13 and 14
     * @param list<string>|null $groups
     */
    public function __construct(
        public array $lengths = [8, 12, 13, 14],
        public string $formatMessage = 'This value is not a GTIN of {{ lengths }} digits.',
        public string $checksumMessage = 'The check digit of this GTIN is wrong.',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    #[Override]
    public function validatedBy(): string
    {
        return GtinValidator::class;
    }

    #[Override]
    public function getTargets(): string
    {
        return self::PROPERTY_CONSTRAINT;
    }
}
