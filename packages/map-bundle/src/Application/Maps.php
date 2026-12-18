<?php

declare(strict_types=1);

namespace Phil\MapBundle\Application;

use DateTimeImmutable;
use Phil\Geo\Coordinates;
use Phil\Geo\Privacy\PrivacyZones;
use Phil\MapBundle\Application\Contract\BaseLayer;
use Phil\MapBundle\Application\Contract\BoothAvailability;
use Phil\MapBundle\Domain\Enum\BoothState;
use Phil\MapBundle\Domain\Exception\InvalidMap;
use Phil\MapBundle\Domain\ValueObject\FloorPlan;
use Phil\MapBundle\Domain\ValueObject\MapPlace;
use Symfony\UX\Map\Bridge\Leaflet\LeafletOptions;
use Symfony\UX\Map\InfoWindow;
use Symfony\UX\Map\Map;
use Symfony\UX\Map\Marker;
use Symfony\UX\Map\Point;
use Symfony\UX\Map\Rectangle;

/**
 * Builds the maps of the bundle on Symfony UX Map: places as markers, grouped when close on the screen, the
 * neighbourhood as areas of the privacy grid, a floor plan with its booths. Each comes with the list that says in text
 * what it shows, and a search over that list. A place or a position inside a privacy zone is on neither.
 *
 * Every text is escaped before it reaches an info window, which Leaflet writes as HTML.
 */
final readonly class Maps
{
    public const int MAX_PLACES = 5000;

    /** The side, in pixels, of the squares of the screen whose markers are grouped into one. */
    public const int CLUSTER_PIXELS = 48;

    public function __construct(
        private BaseLayer $baseLayer,
        private Neighbourhood $neighbourhood,
        private BoothAvailability $booths,
        private MapMessages $messages = new MapMessages(),
    ) {
    }

    /**
     * Places as markers, the map fitted to them unless a center is given; those inside a privacy zone left out.
     *
     * @param iterable<MapPlace> $places
     *
     * @throws InvalidMap when there are neither places outside the zones nor a center, or too many places
     */
    public function places(string $label, iterable $places, ?Coordinates $center = null, float $zoom = 13, ?PrivacyZones $zones = null): MapView
    {
        $map = $this->geographic($center, $zoom, ['cluster' => ['radius' => self::CLUSTER_PIXELS, 'label' => $this->messages->trans('cluster.places')]]);
        $listed = [];

        foreach ($places as $place) {
            if ($zones?->hides($place->coordinates) ?? false) {
                continue;
            }

            if (\count($listed) >= self::MAX_PLACES) {
                throw InvalidMap::because(\sprintf('A map shows %d places at most.', self::MAX_PLACES));
            }

            $map->addMarker(new Marker(
                position: $this->point($place->coordinates),
                title: $place->name,
                infoWindow: new InfoWindow(headerContent: $this->escape($place->name), content: null === $place->description ? null : $this->escape($place->description)),
                extra: ['place' => $place->id, 'href' => $place->link?->value],
                id: $place->id,
            ));
            $listed[] = new ListedPlace($place->name, $place->description, $place->link?->value);
        }

        if (!$center instanceof Coordinates) {
            if ([] === $listed) {
                throw InvalidMap::because('A map without places is given its center.');
            }

            $map->fitBoundsToMarkers();
        }

        return $this->view($map, MapView::PLACES, $label, 'list.places', $listed);
    }

    /**
     * Positions shown as the areas of the privacy grid they fall in, with how many each holds; those inside a privacy
     * zone are not counted.
     *
     * @param iterable<Coordinates> $positions
     *
     * @throws InvalidMap when there are too many positions
     */
    public function neighbourhood(string $label, iterable $positions, Coordinates $center, float $zoom = 12, ?PrivacyZones $zones = null): MapView
    {
        $map = $this->geographic($center, $zoom);
        $listed = [];

        foreach ($this->neighbourhood->areas($zones?->visible($positions) ?? $positions) as $area) {
            $count = $this->messages->trans('neighbourhood.area', ['%count%' => $area->count]);
            $near = $this->messages->trans('neighbourhood.near', ['%coordinates%' => $area->center->blurred(2)->toString()]);
            $map->addRectangle(new Rectangle(
                southWest: $this->point($area->southWest),
                northEast: $this->point($area->northEast),
                infoWindow: new InfoWindow(content: $this->escape($count)),
                extra: ['count' => $area->count],
            ));
            $listed[] = new ListedPlace($count, $near);
        }

        return $this->view($map, MapView::NEIGHBOURHOOD, $label, 'list.neighbourhood', $listed);
    }

    /**
     * A floor plan and its booths, each in the state its resource gives for the period, or unknown without one.
     *
     * @throws InvalidMap when only one end of the period is given, or it ends before it starts
     */
    public function floorPlan(string $label, FloorPlan $plan, ?DateTimeImmutable $start = null, ?DateTimeImmutable $end = null): MapView
    {
        if ((!$start instanceof DateTimeImmutable) !== (!$end instanceof DateTimeImmutable) || ($start instanceof DateTimeImmutable && $end instanceof DateTimeImmutable && $end <= $start)) {
            throw InvalidMap::because('The period of a floor plan has a start and an end after it, or neither.');
        }

        $states = !$start instanceof DateTimeImmutable || !$end instanceof DateTimeImmutable ? [] : $this->booths->states($plan->booths, $start, $end);
        $zoom = $plan->nativeZoom();
        [$top, $right] = [$plan->position(0, $plan->height)[0], $plan->position($plan->width, 0)[1]];
        [$centerLatitude, $centerLongitude] = $plan->position($plan->width / 2, $plan->height / 2);
        $map = new Map(
            options: new LeafletOptions(tileLayer: false, attributionControl: false),
            center: new Point($centerLatitude, $centerLongitude),
            zoom: 0,
            extra: ['phil' => ['plan' => [
                'image' => $plan->image->value,
                'tiles' => $plan->tiles?->value,
                'nativeZoom' => $zoom,
                'bounds' => [[$top, 0.0], [0.0, $right]],
            ]]],
            minZoom: 0,
            maxZoom: $zoom + 2,
        );
        $listed = [];

        foreach ($plan->booths as $booth) {
            $state = $states[$booth->id] ?? BoothState::Unknown;
            $words = $this->messages->trans('booth.'.$state->value);
            [$south, $west] = $plan->position($booth->x, $booth->y + $booth->height);
            [$north, $east] = $plan->position($booth->x + $booth->width, $booth->y);
            $map->addRectangle(new Rectangle(
                southWest: new Point($south, $west),
                northEast: new Point($north, $east),
                infoWindow: new InfoWindow(headerContent: $this->escape($booth->label), content: $this->escape($words)),
                extra: ['booth' => $booth->id, 'state' => $state->value],
                id: $booth->id,
            ));
            $listed[] = new ListedPlace($booth->label, $words);
        }

        return $this->view($map, MapView::PLAN, $label, 'list.plan', $listed);
    }

    /**
     * @param MapView::PLACES|MapView::NEIGHBOURHOOD|MapView::PLAN $kind
     * @param 'list.places'|'list.neighbourhood'|'list.plan'       $title
     * @param list<ListedPlace>                                    $listed
     */
    private function view(Map $map, string $kind, string $label, string $title, array $listed): MapView
    {
        return new MapView($map, $kind, $label, $this->messages->trans($title), $listed, $this->messages->trans('legend.search'), $this->messages->trans('legend.shown'));
    }

    /**
     * @param array<string, mixed> $phil what the bundle's controller reads beside the base layer's
     */
    private function geographic(?Coordinates $center, float $zoom, array $phil = []): Map
    {
        $layer = $this->baseLayer->definition();
        $phil = [...$layer->extra, ...$phil];

        return new Map(
            options: new LeafletOptions(tileLayer: $layer->tileLayer),
            center: $center instanceof Coordinates ? $this->point($center) : null,
            zoom: $zoom,
            extra: [] === $phil ? [] : ['phil' => $phil],
        );
    }

    private function point(Coordinates $coordinates): Point
    {
        return new Point($coordinates->latitude, $coordinates->longitude);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
