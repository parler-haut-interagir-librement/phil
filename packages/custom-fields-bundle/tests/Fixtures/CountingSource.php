<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Fixtures;

use Override;
use Phil\CustomFields\FieldSet;
use Phil\CustomFieldsBundle\Application\Contract\SchemaSourceInterface;
use Phil\CustomFieldsBundle\Application\Schema;

/**
 * A source of empty schemas that counts how often each name is asked for, and may give them under another name.
 */
final class CountingSource implements SchemaSourceInterface
{
    /** @var array<string, int> */
    private array $asked = [];

    /**
     * @param list<string> $names
     */
    public function __construct(
        private readonly array $names,
        private readonly ?string $rename = null,
    ) {
    }

    /**
     * How often each name was asked for.
     *
     * @return array<string, int>
     */
    public function asked(): array
    {
        return $this->asked;
    }

    #[Override]
    public function names(): array
    {
        return $this->names;
    }

    #[Override]
    public function schema(string $name): ?Schema
    {
        $this->asked[$name] = ($this->asked[$name] ?? 0) + 1;

        return \in_array($name, $this->names, true) ? new Schema($this->rename ?? $name, new FieldSet()) : null;
    }
}
