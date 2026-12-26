<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application;

use Normalizer;
use Override;
use Phil\MenuBuilderUi\Application\Contract\DestinationProvider;
use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\Destination;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Destinations written in the configuration: the pages that have their own route, and the site's accounts elsewhere.
 * With a translation domain, their titles and groups are keys of it.
 */
final readonly class FixedDestinations implements DestinationProvider
{
    /** @var list<array{id: string, title: string, group: string|null, route: string|null, parameters: array<string, scalar>, url: string|null}> */
    private array $destinations;

    /**
     * @param array<array-key, array{title: string, group?: string, route?: string, parameters?: array<string, scalar>, url?: string}> $destinations by identifier, each with a `route` or a `url`
     */
    public function __construct(
        array $destinations,
        private ?TranslatorInterface $translator = null,
        private ?string $translationDomain = null,
        private bool $allowLocalhost = false,
    ) {
        $kept = [];

        foreach ($destinations as $id => $destination) {
            if (isset($destination['route']) === isset($destination['url'])) {
                throw InvalidOutline::because(\sprintf('The destination "%s" has a route or a url, one of them.', $id));
            }

            $kept[] = [
                'id' => (string) $id,
                'title' => $destination['title'],
                'group' => $destination['group'] ?? null,
                'route' => $destination['route'] ?? null,
                'parameters' => $destination['parameters'] ?? [],
                'url' => $destination['url'] ?? null,
            ];
        }

        $this->destinations = $kept;
    }

    #[Override]
    public function offer(string $search, string $locale, int $limit): iterable
    {
        foreach ($this->destinations as $destination) {
            $made = $this->make($destination, $locale);

            if ('' === $search || str_contains($this->folded($made->title), $this->folded($search))) {
                yield $made;
            }
        }
    }

    #[Override]
    public function find(array $ids, ?string $locale): iterable
    {
        foreach ($this->destinations as $destination) {
            if (\in_array($destination['id'], $ids, true)) {
                yield $this->make($destination, $locale);
            }
        }
    }

    /**
     * @param array{id: string, title: string, group: string|null, route: string|null, parameters: array<string, scalar>, url: string|null} $destination
     */
    private function make(array $destination, ?string $locale): Destination
    {
        $title = $this->translated($destination['title'], $locale);
        $group = null === $destination['group'] ? null : $this->translated($destination['group'], $locale);

        return null === $destination['route']
            ? Destination::url($destination['id'], $title, $destination['url'] ?? '', $group, $this->allowLocalhost)
            : Destination::route($destination['id'], $title, $destination['route'], $destination['parameters'], $group);
    }

    /**
     * In lower case and without accents: « evenements » finds « Événements ».
     */
    private function folded(string $text): string
    {
        $decomposed = Normalizer::normalize(mb_strtolower($text, 'UTF-8'), Normalizer::FORM_D);

        return preg_replace('/\p{Mn}+/u', '', false === $decomposed ? $text : $decomposed) ?? $text;
    }

    private function translated(string $text, ?string $locale): string
    {
        return $this->translator instanceof TranslatorInterface && null !== $this->translationDomain ? $this->translator->trans($text, [], $this->translationDomain, $locale) : $text;
    }
}
