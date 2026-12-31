<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Form;

use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;

/**
 * What the form of a resource holds.
 */
final class ProfileInput
{
    public ?string $person = null;

    /** @var list<string> */
    public array $calendars = [];

    /** One holiday a line. */
    public ?string $worked = null;

    public static function of(ResourceProfile $profile): self
    {
        $input = new self();
        $input->person = $profile->person();
        $input->calendars = $profile->calendars();
        $input->worked = implode("\n", $profile->worked());

        return $input;
    }

    /**
     * @return list<string>
     */
    public function workedNames(): array
    {
        $lines = preg_split('/\R/u', $this->worked ?? '');

        return false === $lines ? [] : array_values(array_filter(array_map(trim(...), $lines), static fn (string $name): bool => '' !== $name));
    }
}
