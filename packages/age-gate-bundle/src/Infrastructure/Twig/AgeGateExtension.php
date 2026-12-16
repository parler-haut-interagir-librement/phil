<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Infrastructure\Twig;

use Phil\AgeGateBundle\Application\AgeCheck;
use Phil\AgeGateBundle\Application\Contract\AgeRestrictedInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * `phil_age_gate(table)`: what the gate decides of the visitor, as the value of `AgeDecision` — `allowed`, `refused`,
 * `signal-needed` or `undetermined` — so that a page shows the content, a refusal or the form.
 */
final readonly class AgeGateExtension
{
    public function __construct(
        private AgeCheck $check,
    ) {
    }

    #[AsTwigFunction(name: 'phil_age_gate')]
    public function decision(int|AgeRestrictedInterface $content): string
    {
        return $this->check->decide($content)->value;
    }
}
