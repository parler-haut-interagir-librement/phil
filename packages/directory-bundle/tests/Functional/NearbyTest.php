<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Genres;
use Phil\DirectoryBundle\Application\NearbyListing;
use Phil\DirectoryBundle\Infrastructure\Form\NearbyType;
use Phil\DirectoryBundle\Infrastructure\Http\NearbyController;
use Phil\DirectoryBundle\Tests\Fixture\CityGeocoder;
use Phil\Geo\Coordinates;
use Phil\Geo\Geocoding\Geocoder;
use Phil\IndexingConsent\Indexing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

#[CoversClass(NearbyController::class)]
#[CoversClass(NearbyListing::class)]
#[CoversClass(NearbyType::class)]
#[CoversClass(Directory::class)]
final class NearbyTest extends DirectoryTestCase
{
    public function testThePageHoldsEveryListingWithAPositionForTheBrowserToSort(): void
    {
        $this->places();
        $this->client->request('GET', '/balados');
        $this->client->clickLink('Par distance');

        self::assertResponseIsSuccessful();
        self::assertSame(['Montreal', 'Quebec', 'Terrebonne'], $this->texts('ul.phil-directory li a'), 'In the order of the list, past the size of its page.');
        self::assertSame([], $this->texts('ul.phil-directory li[hidden]'));
        $first = $this->client->getCrawler()->filter('ul.phil-directory li')->first();
        self::assertSame(['45.5017', '-73.5673', 'item'], [$first->attr('data-latitude'), $first->attr('data-longitude'), $first->attr('data-phil--geo-bundle--distance-sort-target')]);
        self::assertSelectorExists('p[hidden] button[type="button"]', 'Shown by the script, without which it does nothing.');
        self::assertSame('', $this->client->getCrawler()->filter('[role="status"]')->text());
        self::assertSelectorExists('select#nearby_radius[data-action="phil--directory-bundle--nearby#measure"]');
    }

    public function testACityIsFoundByTheServerAndSortsWithoutAScript(): void
    {
        $this->places();
        $this->client->request('GET', '/balados/par-distance');
        $this->client->submitForm('Chercher', ['nearby[city]' => ' Laval ', 'nearby[radius]' => '25']);

        self::assertResponseIsSuccessful();
        self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame(['Terrebonne', 'Montreal', 'Quebec'], $this->texts('ul.phil-directory li a'));
        self::assertSame(['Quebec'], $this->texts('ul.phil-directory li[hidden] a'), 'Kept in the page, for another origin.');
        self::assertSelectorTextSame('[role="status"]', 'Fiches à 25 km ou moins de Laval : 2');
        self::assertMatchesRegularExpression('/^16,\d km$/u', $this->texts('[data-distance]')[1]);
    }

    /**
     * @param non-empty-string $message
     */
    #[TestWith(['Nulle part', 'Cette ville est introuvable.'])]
    #[TestWith(['Panne', 'Le service de cartes ne répond pas. Réessayez plus tard.'])]
    public function testACityThatIsNotFoundLeavesTheWholeList(string $city, string $message): void
    {
        $this->places();
        $this->client->request('GET', '/balados/par-distance');
        $this->client->submitForm('Chercher', ['nearby[city]' => $city]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$message], $this->texts('form ul li'));
        self::assertCount(3, $this->texts('ul.phil-directory li a'));
        self::assertSame([], $this->texts('ul.phil-directory li[hidden]'));
        self::assertSame('', $this->client->getCrawler()->filter('[role="status"]')->text());
    }

    public function testACityTooLongIsNotSent(): void
    {
        $this->client->request('POST', '/balados/par-distance', ['nearby' => ['city' => ' ', 'radius' => '10']]);
        self::assertResponseIsSuccessful();

        foreach ([121, 120] as $length) {
            $this->client->request('POST', '/balados/par-distance', ['nearby' => ['city' => str_repeat('é', $length), 'radius' => '10']]);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['Cette ville est introuvable.'], $this->texts('form ul li'));
        }

        $geocoder = $this->service(Geocoder::class);
        self::assertInstanceOf(CityGeocoder::class, $geocoder);
        self::assertSame([str_repeat('é', 120)], $geocoder->asked);
        $this->client->request('POST', '/balados/par-distance', ['nearby' => ['city' => 'Laval', 'radius' => '11']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', "Aucune fiche n'a de position.");
    }

    public function testAGenreWithoutTheOptionHasNoSuchPage(): void
    {
        $this->client->request('GET', '/terrains');
        self::assertSelectorNotExists('a[href$="par-distance"]');
        $this->client->request('GET', '/terrains/par-distance');
        self::assertResponseStatusCodeSame(404);
    }

    public function testThePageSaysThatItIsCut(): void
    {
        $this->places();

        foreach ([2 => true, 3 => false] as $max => $cut) {
            $controller = new NearbyController(
                $this->directory,
                $this->service(Genres::class),
                $this->service(FormFactoryInterface::class),
                $this->service(Environment::class),
                null,
                $this->service(TranslatorInterface::class),
                $max,
            );
            $request = Request::create('/balados/par-distance');
            $request->setLocale('fr');
            $this->service(RequestStack::class)->push($request);
            $html = (string) $controller->nearby('podcast', $request)->getContent();

            self::assertSame($max, substr_count($html, '<li '));
            self::assertSame($cut, str_contains($html, 'Cette page montre '.$max.' fiches au plus.'));
            self::assertStringNotContainsString('nearby[city]', $html, 'Without a geocoder, no city is asked.');
        }
    }

    public function testTheNearestComeFirst(): void
    {
        $this->places();
        $near = $this->directory->nearby('podcast', 'fr', Coordinates::of(46.81, -71.2), withClosed: true);

        self::assertSame(['Quebec', 'Terrebonne', 'Montreal'], array_map(static fn (NearbyListing $listing): string => $listing->listing->title(), $near));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function places(): void
    {
        $this->published('ada', 'montreal', ['location' => '45.5017,-73.5673']);
        $this->published('ada', 'quebec', ['location' => '46.8139,-71.2080']);
        $this->published('ada', 'terrebonne', ['location' => '45.7000,-73.6473']);
        $this->published('ada', 'nulle-part');
        $unlisted = $this->published('ada', 'discrete', ['location' => '45.6,-73.7']);
        $this->directory->changeIndexing($unlisted, Indexing::Unlisted, new Actor('ada'));
    }
}
