<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\LinkedRoles;

use InvalidArgumentException;

/**
 * One criterion the site offers to the server's linked roles, such as "member for N days".
 */
final readonly class RoleMetadata
{
    /**
     * @param array<string, string> $nameLocalizations        the name by locale, such as `fr`
     * @param array<string, string> $descriptionLocalizations the description by locale
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $description,
        public MetadataType $type,
        public array $nameLocalizations = [],
        public array $descriptionLocalizations = [],
    ) {
        if (1 !== preg_match('/^[a-z0-9_]{1,50}$/D', $key)) {
            throw new InvalidArgumentException(\sprintf('The metadata key "%s" is not 1 to 50 characters of a-z, 0-9 and _.', $key));
        }

        foreach ([$name, ...$nameLocalizations] as $label) {
            $this->assertLength($label, 100, 'name');
        }

        foreach ([$description, ...$descriptionLocalizations] as $label) {
            $this->assertLength($label, 200, 'description');
        }
    }

    private function assertLength(string $label, int $maximum, string $what): void
    {
        $length = mb_strlen($label);

        if (0 === $length || $length > $maximum) {
            throw new InvalidArgumentException(\sprintf('A metadata %s is 1 to %d characters long.', $what, $maximum));
        }
    }
}
