<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Infrastructure\Routing;

use Override;
use Phil\GlossaryBundle\Application\Contract\TermUrlsInterface;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The address of a term on the application's glossary route, its slug as the fragment: `/glossary#isbn`. The route
 * receives the locale and the glossary key in the parameters the configuration names, when it names them.
 */
final readonly class RouteTermUrls implements TermUrlsInterface
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private string $route,
        private ?string $localeParameter = null,
        private ?string $glossaryParameter = null,
        private int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH,
    ) {
    }

    #[Override]
    public function url(GlossaryEntry $entry, GlossaryScope $scope): string
    {
        $parameters = ['_fragment' => $entry->slug->value];

        if (null !== $this->localeParameter) {
            $parameters[$this->localeParameter] = $scope->locale;
        }

        if (null !== $this->glossaryParameter) {
            $parameters[$this->glossaryParameter] = $scope->glossary;
        }

        return $this->urlGenerator->generate($this->route, $parameters, $this->referenceType);
    }
}
