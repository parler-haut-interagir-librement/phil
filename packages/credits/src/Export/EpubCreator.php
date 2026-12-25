<?php

declare(strict_types=1);

namespace Phil\Credits\Export;

use Phil\Credits\CreditedContributor;
use Phil\Credits\Relator;

/**
 * A contributor as the metadata of an EPUB names them: the values `Creator` of phil/epub takes, or any other writer.
 */
final readonly class EpubCreator
{
    /**
     * @param list<string> $roles  MARC codes; none for a role the vocabulary lacks
     * @param string|null  $fileAs the form of the name used to sort
     */
    private function __construct(
        public string $name,
        public array $roles,
        public ?string $fileAs,
    ) {
    }

    /**
     * @param list<Relator> $first the roles written before the others
     */
    public static function from(CreditedContributor $credited, array $first = []): self
    {
        $before = [];
        $after = [];

        foreach ($credited->roles as $role) {
            if ($role->relator instanceof Relator) {
                if (\in_array($role->relator, $first, true)) {
                    $before[] = $role->relator->value;
                } else {
                    $after[] = $role->relator->value;
                }
            }
        }

        return new self($credited->contributor->name, array_values(array_unique([...$before, ...$after])), $credited->contributor->sortName);
    }

    /**
     * The first role, for a writer that takes one.
     */
    public function role(): ?string
    {
        return $this->roles[0] ?? null;
    }
}
