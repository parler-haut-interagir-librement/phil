<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Http;

use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Subject;
use Phil\AccessibilityInfo\View\SchemaOrg;
use Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * The public page of a venue or an event: what CAN-ASC-5.2.1 asks to publish, with the disruptions under way or
 * announced, and its schema.org description for search engines.
 */
final readonly class PageController
{
    public const string ROUTE = 'phil_accessibility_info';

    public const string TEMPLATE = '@PhilAccessibilityInfo/page.html.twig';

    public function __construct(
        private InfoStore $infos,
        private Environment $twig,
        private ClockInterface $clock,
        private string $layout,
        private int $maxAge,
    ) {
    }

    public function __invoke(string $key): Response
    {
        $info = $this->infos->find(InfoKey::of($key)) ?? throw new NotFoundHttpException('No accessibility information has this key.');

        $html = $this->twig->render(self::TEMPLATE, [
            'layout' => $this->layout,
            'info' => $info,
            'disruptions' => $info->currentDisruptions($this->clock->now()),
            'json_ld' => self::jsonLd($info),
        ]);

        // A disruption starts or ends on its own: the page is not kept longer than the configuration allows.
        return new Response($html, Response::HTTP_OK, ['Cache-Control' => 0 === $this->maxAge ? 'no-cache' : 'public, max-age='.$this->maxAge]);
    }

    /**
     * The schema.org description, safe inside a script element: "<", ">", "&" and quotes are escaped as \u sequences.
     */
    public static function jsonLd(AccessibilityInfo $info): string
    {
        $place = ['@type' => 'Place', 'name' => $info->name, 'amenityFeature' => SchemaOrg::amenityFeatures($info)];
        $document = Subject::Event === $info->subject
            ? ['@context' => 'https://schema.org', '@type' => 'Event', 'name' => $info->name, 'location' => $place]
            : ['@context' => 'https://schema.org', ...$place];

        return json_encode($document, \JSON_THROW_ON_ERROR | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
