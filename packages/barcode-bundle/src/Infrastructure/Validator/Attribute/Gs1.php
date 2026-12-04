<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Infrastructure\Validator\Attribute;

use Attribute;
use Override;
use Phil\BarcodeBundle\Infrastructure\Validator\Gs1Validator;
use Symfony\Component\Validator\Constraint;

/**
 * GS1 elements, written as a legend — `(01)09506000134352(17)261231` — or as data with the group separator: each
 * identifier known, each value of its format, and the identifiers required present.
 *
 * Null and the empty string are valid: add `NotBlank` to require a value.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Gs1 extends Constraint
{
    public const string INVALID_ERROR = '4c3a5f1e-0b7d-4c55-9f0e-6a1b2d3c4e31';

    public const string MISSING_IDENTIFIER_ERROR = '4c3a5f1e-0b7d-4c55-9f0e-6a1b2d3c4e32';

    protected const array ERROR_NAMES = [
        self::INVALID_ERROR => 'INVALID_ERROR',
        self::MISSING_IDENTIFIER_ERROR => 'MISSING_IDENTIFIER_ERROR',
    ];

    /**
     * @param list<string>      $required the identifiers that must be present, `['01', '17']`
     * @param list<string>|null $groups
     */
    public function __construct(
        public array $required = [],
        public string $message = 'This value is not a valid GS1 element string.',
        public string $missingMessage = 'This GS1 element string lacks the identifier ({{ identifier }}).',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    #[Override]
    public function validatedBy(): string
    {
        return Gs1Validator::class;
    }

    #[Override]
    public function getTargets(): string
    {
        return self::PROPERTY_CONSTRAINT;
    }
}
