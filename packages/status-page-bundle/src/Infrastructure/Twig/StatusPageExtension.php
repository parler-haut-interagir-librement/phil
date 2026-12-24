<?php

declare(strict_types=1);

namespace Phil\StatusPageBundle\Infrastructure\Twig;

use Phil\StatusPageBundle\Domain\Status\ComponentStatus;
use Twig\Attribute\AsTwigFunction;

/**
 * `phil_status_variant()`, the variant of the Badge recipe a state is drawn with — the state's name is always written
 * beside it, so colour is never the only sign.
 */
final readonly class StatusPageExtension
{
    #[AsTwigFunction(name: 'phil_status_variant')]
    public function variant(ComponentStatus $status): string
    {
        return match ($status) {
            ComponentStatus::Operational => 'outline',
            ComponentStatus::Maintenance, ComponentStatus::Degraded => 'secondary',
            ComponentStatus::PartialOutage, ComponentStatus::MajorOutage => 'destructive',
        };
    }
}
