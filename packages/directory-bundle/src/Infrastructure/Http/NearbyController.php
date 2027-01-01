<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Http;

use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Genres;
use Phil\DirectoryBundle\Application\NearbyListing;
use Phil\DirectoryBundle\Infrastructure\Form\FormErrors;
use Phil\DirectoryBundle\Infrastructure\Form\NearbyType;
use Phil\Geo\Coordinates;
use Phil\Geo\Distance;
use Phil\Geo\Exception\GeoException;
use Phil\Geo\Geocoding\Geocoder;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The listings of a genre by distance. From the visitor's own position, the browser sorts and filters them, and sends
 * it nowhere: the page holds every listing that has a position. From a city, when the site has a geocoder, the server
 * does it, and the page needs no script; the name of the city, posted so that no log of addresses keeps it, goes to the
 * provider of the geocoder.
 */
final readonly class NearbyController
{
    /** How many listings the page holds at most; past it, the page says so. */
    public const int MAX_LISTINGS = 1000;

    private FormErrors $errors;

    public function __construct(
        private Directory $directory,
        private Genres $genres,
        private FormFactoryInterface $forms,
        private Environment $twig,
        private ?Geocoder $geocoder = null,
        ?TranslatorInterface $translator = null,
        /** @var int<1, max> */
        private int $maxListings = self::MAX_LISTINGS,
    ) {
        $this->errors = new FormErrors($translator);
    }

    public function nearby(string $genre, Request $request): Response
    {
        $form = $this->forms->create(NearbyType::class, null, ['city' => $this->geocoder instanceof Geocoder])->handleRequest($request);
        $valid = $form->isSubmitted() && $form->isValid();
        $data = $valid ? $form->getData() : [];
        $city = \is_string($data['city'] ?? null) ? $data['city'] : '';
        $origin = $this->geocoder instanceof Geocoder && '' !== $city ? $this->locate($this->geocoder, $form, $city, $request->getLocale()) : null;
        $radius = \is_int($data['radius'] ?? null) ? $data['radius'] : NearbyType::DEFAULT_RADIUS;
        $declared = $this->genres->get($genre);
        $all = $this->directory->nearby($genre, $request->getLocale(), $origin, $declared->listClosed);
        $listings = \array_slice($all, 0, $this->maxListings);

        $response = new Response($this->twig->render('@PhilDirectory/nearby.html.twig', [
            'genre' => $declared,
            'form' => $form->createView(),
            'listings' => $listings,
            'cut' => \count($all) > $this->maxListings,
            'max' => $this->maxListings,
            'city' => $origin instanceof Coordinates ? $city : null,
            'radius' => $radius,
            'within' => \count(array_filter($listings, static fn (NearbyListing $near): bool => $near->isWithin(Distance::kilometers($radius)))),
            'reach' => Distance::kilometers($radius),
        ]), $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);

        if ($form->isSubmitted()) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }

    /**
     * Where a city is, or null with an error on its field: a provider that fails leaves the whole list.
     *
     * @param FormInterface<array<string, mixed>|null> $form
     */
    private function locate(Geocoder $geocoder, FormInterface $form, string $city, string $locale): ?Coordinates
    {
        if (mb_strlen($city) > NearbyType::MAX_CITY_LENGTH) {
            $form->get('city')->addError($this->errors->error('phil_directory.nearby_city_unknown'));

            return null;
        }

        try {
            $place = $geocoder->geocode($city, $locale)[0] ?? null;
        } catch (GeoException) {
            $form->get('city')->addError($this->errors->error('phil_directory.nearby_city_failed'));

            return null;
        }

        if (null === $place) {
            $form->get('city')->addError($this->errors->error('phil_directory.nearby_city_unknown'));
        }

        return $place?->coordinates;
    }
}
