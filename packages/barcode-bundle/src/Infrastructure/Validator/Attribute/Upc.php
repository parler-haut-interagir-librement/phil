<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Infrastructure\Validator\Attribute;

use Attribute;
use Override;
use Phil\BarcodeBundle\Infrastructure\Validator\UpcValidator;
use Symfony\Component\Validator\Constraint;

/**
 * A UPC-A of twelve digits, or a UPC-E of eight — number system 0 or 1 — when allowed, with its check digit.
 *
 * Null and the empty string are valid: add `NotBlank` to require a value.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Upc extends Constraint
{
    public const string INVALID_FORMAT_ERROR = '4c3a5f1e-0b7d-4c55-9f0e-6a1b2d3c4e11';

    public const string CHECKSUM_FAILED_ERROR = '4c3a5f1e-0b7d-4c55-9f0e-6a1b2d3c4e12';

    protected const array ERROR_NAMES = [
        self::INVALID_FORMAT_ERROR => 'INVALID_FORMAT_ERROR',
        self::CHECKSUM_FAILED_ERROR => 'CHECKSUM_FAILED_ERROR',
    ];

    /**
     * @param list<string>|null $groups
     */
    public function __construct(
        public bool $allowUpcE = true,
        public string $formatMessage = 'This value is not a UPC.',
        public string $checksumMessage = 'The check digit of this UPC is wrong.',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    #[Override]
    public function validatedBy(): string
    {
        return UpcValidator::class;
    }

    #[Override]
    public function getTargets(): string
    {
        return self::PROPERTY_CONSTRAINT;
    }
}
