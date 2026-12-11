<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Profile;

use Phil\ImportWizard\Exception\InvalidProfile;

/**
 * The total a file declares on a row of its own — `Total des exemplaires` at the foot of a delivery note —, compared
 * with the sum of a whole-number column over the rows the import writes. The row whose cell reads as the label,
 * folded, is the total row: it is neither created nor refused.
 */
final readonly class Total
{
    public function __construct(
        public string $column,
        public string $label,
    ) {
        if ('' === HeaderName::fold($label)) {
            throw InvalidProfile::because('The label of a total needs a letter or a digit.');
        }
    }

    /**
     * Whether a row is the total row: one of its cells reads as the label.
     *
     * @param list<string> $cells
     */
    public function isTotalRow(array $cells): bool
    {
        $label = HeaderName::fold($this->label);

        return array_any($cells, static fn (string $cell): bool => HeaderName::fold($cell) === $label);
    }

    /**
     * @return array{column: string, label: string}
     */
    public function toArray(): array
    {
        return ['column' => $this->column, 'label' => $this->label];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data, string $path = 'total'): self
    {
        return new self(ProfileData::string($data, 'column', $path), ProfileData::string($data, 'label', $path));
    }
}
