<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Infrastructure\Validator\Attribute;

use Attribute;
use Override;
use Phil\Barcode\Barcode;
use Phil\BarcodeBundle\Infrastructure\Validator\Code128Validator;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Exception\InvalidArgumentException;

/**
 * A text a Code 128 can hold: characters of ASCII, as many as allowed — 128 at most, 48 for a label a logistics
 * scanner reads well.
 *
 * Null and the empty string are valid: add `NotBlank` to require a value.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Code128 extends Constraint
{
    public const string INVALID_CHARACTERS_ERROR = '4c3a5f1e-0b7d-4c55-9f0e-6a1b2d3c4e21';

    public const string TOO_LONG_ERROR = '4c3a5f1e-0b7d-4c55-9f0e-6a1b2d3c4e22';

    protected const array ERROR_NAMES = [
        self::INVALID_CHARACTERS_ERROR => 'INVALID_CHARACTERS_ERROR',
        self::TOO_LONG_ERROR => 'TOO_LONG_ERROR',
    ];

    /**
     * @param list<string>|null $groups
     *
     * @throws InvalidArgumentException when the most characters is out of 1 to 128
     */
    public function __construct(
        public int $maxLength = Barcode::MAX_CODE128,
        public string $charactersMessage = 'This value holds characters a Code 128 cannot.',
        public string $lengthMessage = 'This value is too long for a Code 128: {{ limit }} characters at most.',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        if ($maxLength < 1 || $maxLength > Barcode::MAX_CODE128) {
            throw new InvalidArgumentException(\sprintf('The most characters of a Code 128 must be from 1 to %d; got %d.', Barcode::MAX_CODE128, $maxLength));
        }

        parent::__construct(null, $groups, $payload);
    }

    #[Override]
    public function validatedBy(): string
    {
        return Code128Validator::class;
    }

    #[Override]
    public function getTargets(): string
    {
        return self::PROPERTY_CONSTRAINT;
    }
}
