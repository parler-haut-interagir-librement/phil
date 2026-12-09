<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Application\Rectification;

use Phil\PrivacyBundle\Application\Contract\RectificationLinks;
use Phil\PrivacyBundle\Domain\Rectification\RectificationLink;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;

/**
 * The forms of every module where a member corrects their information, sorted by module then in each module's order,
 * so that the preferences show them the same way on every visit.
 */
final readonly class RectificationForms
{
    /**
     * @param iterable<RectificationLinks> $modules
     */
    public function __construct(
        private iterable $modules,
    ) {
    }

    /**
     * @return list<RectificationLink>
     */
    public function of(DataSubject $subject): array
    {
        $links = [];

        foreach ($this->modules as $module) {
            array_push($links, ...$module->links($subject));
        }

        usort($links, static fn (RectificationLink $a, RectificationLink $b): int => strcmp($a->module->value, $b->module->value));

        return $links;
    }
}
