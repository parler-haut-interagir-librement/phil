<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;

/**
 * The biography of a person of the team: a name, a role, the text a journalist may quote, and an optional portrait,
 * a medium of phil/media-bundle.
 */
final readonly class Biography
{
    public const int NAME_LENGTH = 120;

    public const int ROLE_LENGTH = 120;

    public const int TEXT_LENGTH = 5000;

    /** @var non-empty-string */
    public string $name;

    public ?string $role;

    /** @var non-empty-string */
    public string $text;

    /** @var non-empty-string|null */
    public ?string $portrait;

    /**
     * @throws InvalidPressKit
     */
    public function __construct(string $name, string $text, ?string $role = null, ?string $portrait = null)
    {
        $this->name = Text::of($name, self::NAME_LENGTH, 'name of a biography');
        $this->text = Text::lines($text, self::TEXT_LENGTH, 'text of a biography');
        $this->role = Text::optional($role, self::ROLE_LENGTH, 'role of a biography');
        $this->portrait = null === $portrait ? null : Text::medium($portrait, 'a portrait');
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function fromArray(array $values): self
    {
        return new self(Values::string($values, 'name'), Values::string($values, 'text'), Values::optional($values, 'role'), Values::optional($values, 'portrait'));
    }

    /**
     * @return array{name: string, role: ?string, text: string, portrait: ?string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'role' => $this->role, 'text' => $this->text, 'portrait' => $this->portrait];
    }
}
