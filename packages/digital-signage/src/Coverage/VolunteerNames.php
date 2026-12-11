<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Coverage;

/**
 * The name a screen may show for a volunteer, implemented by the application from its members' consent.
 */
interface VolunteerNames
{
    /**
     * @return ?string null to keep the volunteer off the screen, while their place still counts as filled
     */
    public function nameOf(string $volunteer): ?string;
}
