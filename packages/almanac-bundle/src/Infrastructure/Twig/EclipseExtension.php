<?php

declare(strict_types=1);

namespace Phil\AlmanacBundle\Infrastructure\Twig;

use Phil\Almanac\Astronomy\EclipseView;
use Phil\Almanac\Astronomy\LunarEclipse;
use Phil\Almanac\Astronomy\SolarEclipse;
use Phil\Almanac\ComputedDate;
use Phil\AlmanacBundle\Application\LocalEclipses;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Whether the region of the site sees an eclipse, in Twig: `almanac_eclipse_view(eclipse)` and
 * `almanac_eclipse_mention(eclipse)`. Both take an eclipse of `almanac_eclipses()` or a date of `almanac_dates()`.
 */
final readonly class EclipseExtension
{
    private const string DOMAIN = 'phil_almanac';

    public function __construct(
        private LocalEclipses $eclipses,
        private TranslatorInterface $translator,
        private ?string $region = null,
    ) {
    }

    /**
     * What the region sees and when, from its place that sees it best; null when it sees nothing, when the site has no
     * region, or for a date that is no eclipse.
     */
    #[AsTwigFunction('almanac_eclipse_view')]
    public function view(SolarEclipse|LunarEclipse|ComputedDate $eclipse): ?EclipseView
    {
        $eclipse = $eclipse instanceof ComputedDate ? LocalEclipses::eclipseOf($eclipse) : $eclipse;

        return null === $eclipse ? null : $this->eclipses->view($eclipse);
    }

    /**
     * The mention to write beside an eclipse, translated: "Partial, visible from Quebec", "Not visible from Quebec".
     * Null when the site has no region, and for a date that is no eclipse.
     */
    #[AsTwigFunction('almanac_eclipse_mention')]
    public function mention(SolarEclipse|LunarEclipse|ComputedDate $eclipse, ?string $locale = null): ?string
    {
        $eclipse = $eclipse instanceof ComputedDate ? LocalEclipses::eclipseOf($eclipse) : $eclipse;

        if (null === $eclipse || !$this->eclipses->hasRegion()) {
            return null;
        }

        $region = $this->translator->trans($this->region ?? 'phil_almanac.eclipse.here', [], self::DOMAIN, $locale);

        return $this->translator->trans('phil_almanac.eclipse.'.($this->eclipses->view($eclipse)->kind->value ?? 'none'), ['%region%' => $region], self::DOMAIN, $locale);
    }
}
