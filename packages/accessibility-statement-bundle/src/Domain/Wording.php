<?php

declare(strict_types=1);

namespace Phil\AccessibilityStatementBundle\Domain;

use Phil\AccessibilityStatement\ConformanceTarget;
use Phil\AccessibilityStatement\Framework;

/**
 * The wording of the page, and the standards it names: each but `wcag` speaks of one standard, by its edition, and the
 * target WCAG it requires — never of the target the statement chose, which may be stronger. A statement that names no
 * standard is read under the wording's first, the edition that binds today.
 */
enum Wording: string
{
    case Wcag = 'wcag';

    case En301549 = 'en-301-549';

    case Aca = 'aca';

    case Sgqri008 = 'sgqri-008';

    /**
     * The standards the wording speaks of, the one that applies by default first; none for `wcag`, which names the
     * statement's own, when it has one.
     *
     * @return list<Framework>
     */
    public function frameworks(): array
    {
        return match ($this) {
            self::Wcag => [],
            self::En301549 => [Framework::En301549V321, Framework::En301549V411],
            self::Aca => [Framework::CanAscEn301549],
            self::Sgqri008 => [Framework::Sgqri008],
        };
    }

    /**
     * The standard the page names for the target: the statement's own when the wording speaks of it, otherwise the
     * wording's default.
     */
    public function framework(ConformanceTarget $target): ?Framework
    {
        if (self::Wcag === $this) {
            return $target->framework;
        }

        return \in_array($target->framework, $this->frameworks(), true) ? $target->framework : $this->frameworks()[0];
    }

    /**
     * Why a statement of this target does not go with the wording — a standard the wording does not speak of, or a
     * target weaker than the standard requires —, or null when it does.
     */
    public function refusal(ConformanceTarget $target): ?string
    {
        if ($target->framework instanceof Framework && self::Wcag !== $this && !\in_array($target->framework, $this->frameworks(), true)) {
            return \sprintf('The wording "%s" speaks of %s, not of %s.', $this->value, implode(' or ', array_map(static fn (Framework $framework): string => $framework->title(), $this->frameworks())), $target->framework->title());
        }

        $framework = $this->framework($target);

        if ($framework instanceof Framework && !$target->meets($framework->requiredTarget())) {
            return \sprintf('%s requires %s or more; the statement claims %s.', $framework->title(), $framework->requiredTarget()->describe(), $target->describe());
        }

        return null;
    }
}
