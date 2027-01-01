<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use DateTimeImmutable;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Contract\GenreCategories;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\ListingCategory;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Infrastructure\CustomFields\CustomGenreFields;
use Phil\DirectoryBundle\Infrastructure\Http\DirectoryController;
use Phil\DirectoryBundle\Infrastructure\OpeningHours\LibraryGenreHours;
use Phil\DirectoryBundle\Infrastructure\Taxonomy\AssignPublishedCategories;
use Phil\DirectoryBundle\Infrastructure\Taxonomy\TaxonomyGenreCategories;
use Phil\InstantMessenger\KnownMessenger;
use Phil\Resource\ResourceReference;
use Phil\TaxonomyBundle\Domain\Model\Category;
use Phil\Url\KnownUrlType;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * What a genre adds to its listings — fields, categories, opening hours — and the closed ones, from the form to the page.
 */
#[CoversClass(Directory::class)]
#[CoversClass(DirectoryController::class)]
#[CoversClass(CustomGenreFields::class)]
#[CoversClass(LibraryGenreHours::class)]
#[CoversClass(TaxonomyGenreCategories::class)]
#[CoversClass(AssignPublishedCategories::class)]
final class GenreDataTest extends GenreDataTestCase
{
    private const array HOURS = ['timezone' => 'America/Toronto', 'week' => [1 => '09:00-17:00'], 'specials' => []];

    public function testAListingIsWrittenWithWhatItsGenreAdds(): void
    {
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/musees/ajouter');
        self::assertResponseIsSuccessful();
        self::assertSame(['Art', '— Peinture', 'Science'], $this->texts('select[name="listing[categories][]"] option'));
        self::assertSelectorNotExists('[name="listing[fields][note]"]');

        $this->client->submitForm('Enregistrer', ['listing[excerptTitle]' => 'Musée A', 'listing[slug]' => 'musee-a', 'listing[fields][founded]' => '12']);
        self::assertResponseStatusCodeSame(422);

        $this->client->submitForm('Enregistrer', [
            'listing[excerptTitle]' => 'Musée A',
            'listing[slug]' => 'musee-a',
            'listing[fields][founded]' => '1902',
            'listing[categories]' => [$this->categories['peinture']->id],
            'listing[openingHours][monday]' => '09:00-17:00',
        ]);
        self::assertResponseRedirects();
        $edit = (string) $this->client->getResponse()->headers->get('Location');

        $this->client->request('GET', '/musees/musee-a');
        self::assertResponseIsSuccessful();
        self::assertSame(['Fondation'], $this->texts('.custom-fields dt'));
        self::assertSame(['1902'], $this->texts('.custom-fields dd'));
        self::assertSame(['Peinture'], $this->texts('.phil-directory-categories a'));
        self::assertSelectorTextContains('.phil-directory-hours h2', "Heures d'ouverture");
        self::assertSelectorExists('.phil-directory-hours table.opening-hours');
        self::assertSelectorNotExists('.phil-directory-closed');

        // A field the form does not show keeps its value.
        $reference = ContentReference::of('listing', explode('/', $edit)[2]);
        $this->directory->edit($reference, 'fr', ['fields' => ['founded' => 1902, 'note' => 'À revoir']], self::admin());
        $this->client->request('GET', $edit);
        self::assertInputValueSame('listing[fields][founded]', '1902');
        self::assertInputValueSame('listing[openingHours][monday]', '09:00-17:00');
        self::assertSame(['— Peinture'], $this->texts('select[name="listing[categories][]"] option[selected]'));
        $this->client->submitForm('Enregistrer', ['listing[categories]' => [], 'listing[openingHours][monday]' => '']);
        $this->client->request('GET', '/musees/musee-a');
        self::assertSelectorNotExists('.phil-directory-categories');
        self::assertSelectorNotExists('.phil-directory-hours');
        self::assertSame(['1902'], $this->texts('.custom-fields dd'));
        self::assertSame(['founded' => 1902, 'note' => 'À revoir'], $this->directory->draft($reference, 'fr')['fields']);
    }

    public function testAGenreThatAddsNothingKeepsItsFormAndRefusesTheData(): void
    {
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/clubs/ajouter');
        self::assertSelectorExists('[name^="listing[related][meets_at]"]');

        foreach (['fields', 'categories', 'openingHours'] as $field) {
            self::assertSelectorNotExists('[name^="listing['.$field.']"]');
        }

        $this->client->submitForm('Enregistrer', ['listing[excerptTitle]' => 'Club', 'listing[slug]' => 'club']);
        $this->client->request('GET', '/clubs/club');
        self::assertSelectorNotExists('.custom-fields, .phil-directory-categories, .phil-directory-hours');
        $this->client->request('GET', '/clubs?category=art');
        self::assertResponseIsSuccessful();
        self::assertSame(['Club'], $this->texts('ul.phil-directory a'));

        foreach ([
            'The listings of the genre "club" have no fields of its own.' => ['fields' => ['founded' => 1902]],
            'The listings of the genre "club" have no categories.' => ['categories' => ['art']],
            'The listings of the genre "club" have no opening hours.' => ['openingHours' => self::HOURS],
        ] as $message => $data) {
            $this->refused($message, fn (): ContentReference => $this->directory->create('club', 'fr', $data, self::admin()));
        }
    }

    public function testTheDataOfAGenreIsChecked(): void
    {
        $create = fn (array $data): ContentReference => $this->directory->create('museum', 'fr', $data, self::admin());

        $this->refused('The fields of the listing are refused: founded (required).', static fn (): ContentReference => $create([]));
        $this->refused('The fields of the listing are refused: founded (below_minimum), themes (not_a_choice).', static fn (): ContentReference => $create(['fields' => ['founded' => 3, 'themes' => ['Danse']]]));
        $this->refused('The category "autre" is not one of those under "musees".', static fn (): ContentReference => $create(['fields' => ['founded' => 1902], 'categories' => ['autre']]));
        $this->refused('The category "musees" is not one of those under "musees".', static fn (): ContentReference => $create(['fields' => ['founded' => 1902], 'categories' => ['musees']]));
        $this->refused('The category "none" is not one of those under "musees".', static fn (): ContentReference => $create(['fields' => ['founded' => 1902], 'categories' => ['none']]));
        $this->refused(null, static fn (): ContentReference => $create(['fields' => ['founded' => 1902], 'openingHours' => ['week' => []]]));
        self::assertSame([], $this->directory->published('museum', 'fr'));

        $reference = $create(['fields' => ['founded' => 1902, 'themes' => ['Science', 'Art'], 'note' => 'À revoir'], 'categories' => ['art', $this->categories['art']->id, 'science'], 'openingHours' => self::HOURS]);
        $draft = $this->directory->draft($reference, 'fr');
        self::assertSame(['founded' => 1902, 'themes' => ['Science', 'Art'], 'note' => 'À revoir'], $draft['fields']);
        self::assertSame([$this->categories['art']->id, $this->categories['science']->id], $draft['categories']);
        self::assertSame(self::HOURS, $draft['openingHours']);

        // An absent key changes nothing, and null clears.
        $this->directory->edit($reference, 'fr', ['excerptTitle' => 'Musée'], self::admin());
        self::assertSame($draft['fields'], $this->directory->draft($reference, 'fr')['fields']);
        $this->directory->edit($reference, 'fr', ['categories' => null, 'openingHours' => null], self::admin());
        self::assertSame([[], null], [$this->directory->draft($reference, 'fr')['categories'], $this->directory->draft($reference, 'fr')['openingHours']]);
        $this->refused('The fields of the listing are refused: founded (required).', fn () => $this->directory->edit($reference, 'fr', ['fields' => null], self::admin()));
    }

    public function testAFieldItsConditionHidesKeepsItsValue(): void
    {
        $fields = ['founded' => 1902, 'themes' => ['Art'], 'movement' => 'Cubisme'];
        $reference = $this->directory->create('museum', 'fr', ['fields' => $fields], self::admin());
        $this->directory->edit($reference, 'fr', ['fields' => ['founded' => 1902, 'themes' => ['Science']]], self::admin());
        self::assertSame(['founded' => 1902, 'themes' => ['Science'], 'movement' => 'Cubisme'], $this->directory->draft($reference, 'fr')['fields']);
    }

    public function testTheCategoriesOfAGenreAreNamedByIdentifierOrKeyAndGivenInTheOrderOfTheTree(): void
    {
        $categories = $this->service('test.categories', GenreCategories::class);
        ['art' => $art, 'science' => $science] = $this->categories;
        // The key of one is the identifier of another: the identifier wins.
        $this->taxonomy->createCategory($art->id, $this->categories['musees'], ['fr' => 'Homonyme'], 2);
        self::assertSame([$science->id, $art->id], $categories->identifiers('musees', ['science', $art->id, 'art']));

        $reference = $this->museum('a', ['science', 'peinture']);
        self::assertSame(['science'], array_map(static fn (ListingCategory $category): string => $category->key, $categories->of('musees', $reference, [$science->id], 'fr')));

        // One of those a version names is merged: the other stays, though the listing is not in it yet.
        $this->taxonomy->mergeCategories($this->categories['peinture'], $science);
        $this->manager->clear();
        self::assertSame(['art', 'science'], array_column($categories->of('musees', $reference, [$art->id, $this->categories['peinture']->id], 'fr'), 'key'));
    }

    public function testAListingOfNoGenreIsPublishedInNoCategory(): void
    {
        $contents = $this->service('test.contents', ContentManager::class);
        $reference = $contents->create('listing', 'fr', ['excerptTitle' => 'A', 'slug' => 'a']);
        $contents->publish($reference, 'fr');
        self::assertSame([], $this->taxonomy->categoriesOf(ResourceReference::of('listing', $reference->resourceId)));
    }

    public function testTheListOfAGenreIsCutByCategory(): void
    {
        foreach (['a' => 'peinture', 'b' => 'art', 'c' => 'peinture', 'd' => 'science'] as $slug => $category) {
            $this->museum($slug, [$category]);
        }

        $this->client->request('GET', '/musees');
        self::assertSame(['Art', 'Peinture', 'Science'], $this->texts('nav.phil-directory-categories a'));
        self::assertSelectorNotExists('[aria-current]');
        self::assertSame('/musees?page=2', $this->client->getCrawler()->filter('a[rel=next]')->attr('href'));

        $this->client->request('GET', '/musees?category=art');
        self::assertSame(['Art'], $this->texts('[aria-current=page]'));
        self::assertSame(['a', 'b'], $this->texts('ul.phil-directory a'));
        self::assertSame('/musees?page=2&category=art', $this->client->getCrawler()->filter('a[rel=next]')->attr('href'));
        $this->client->request('GET', '/musees?page=2&category=art');
        self::assertSame(['c'], $this->texts('ul.phil-directory a'));
        self::assertSame('/musees?category=art', $this->client->getCrawler()->filter('a[rel=prev]')->attr('href'));

        foreach (['autre', 'musees', 'none'] as $unknown) {
            $this->client->request('GET', '/musees?category='.$unknown);
            self::assertResponseStatusCodeSame(404);
            self::assertSame([], $this->directory->published('museum', 'fr', category: $unknown));
        }

        self::assertSame([], $this->directory->published('club', 'fr', category: 'art'));
    }

    public function testTheCategoriesFollowWhatIsPublished(): void
    {
        $reference = $this->museum('a', ['art']);
        $resource = ResourceReference::of('listing', $reference->resourceId);
        $keys = fn (): array => array_map(static fn (Category $category): string => $category->key(), $this->taxonomy->categoriesOf($resource));
        // Given by the application, in another branch: never touched.
        $this->taxonomy->categorize($resource, [$this->categories['art'], $this->categories['autre']]);

        $this->directory->addEditor($reference, 'ada', self::admin());
        $this->directory->edit($reference, 'fr', ['categories' => ['science']], new Actor('ada'));
        self::assertEqualsCanonicalizing(['art', 'autre'], $keys());

        // Published around the directory, as the administration of content-bundle and a schedule do.
        $this->service('test.contents', ContentManager::class)->publish($reference, 'fr');
        self::assertEqualsCanonicalizing(['science', 'autre'], $keys());

        // A merge moves the listing: its next version keeps the category that took the place of the one it names.
        $this->taxonomy->mergeCategories($this->categories['science'], $this->categories['peinture']);
        $this->manager->clear();
        $categories = $this->service('test.categories', GenreCategories::class);
        self::assertSame(['peinture'], array_column($categories->of('musees', $reference, [$this->categories['science']->id], 'fr'), 'key'));
        $this->directory->edit($reference, 'fr', ['excerptTitle' => 'B'], self::admin());
        self::assertEqualsCanonicalizing(['peinture', 'autre'], $keys());

        $this->directory->edit($reference, 'fr', ['categories' => []], self::admin());
        self::assertSame(['autre'], $keys());

        self::assertSame([], $categories->all('none', 'fr'));
        self::assertNull($categories->listingsIn('none', 'art'));
        $categories->assign('none', $reference, [$this->categories['art']->id]);
        self::assertSame(['autre'], $keys());
    }

    public function testAClosedListingSaysSinceWhenAndLeavesTheListOfItsGenre(): void
    {
        $museum = $this->museum('a', []);
        $club = $this->directory->create('club', 'fr', ['excerptTitle' => 'Club', 'slug' => 'club', 'related' => ['meets_at' => [$museum->resourceId]]], self::admin());
        $editors = '/musees/'.$museum->resourceId.'/redacteurs';
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', $editors);
        self::assertSame('2026-12-31', $this->client->getCrawler()->filter('[name="editors[closedOn]"]')->attr('max'));

        $this->client->submitForm('Enregistrer', ['editors[closed]' => '1', 'editors[closedOn]' => '2027-01-01']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['La date de fermeture est encore à venir.'], $this->texts('form ul li'));
        $this->client->submitForm('Enregistrer', ['editors[closed]' => '1', 'editors[closedOn]' => '2026-11-02']);
        self::assertResponseRedirects($editors);
        $this->manager->clear();

        $this->client->request('GET', '/musees/a');
        self::assertSelectorTextSame('p.phil-directory-closed', 'Fermé depuis le 2026-11-02.');
        $this->client->request('GET', '/musees');
        self::assertSelectorTextContains('ul.phil-directory', 'Aucune fiche');
        self::assertCount(1, $this->directory->published('museum', 'fr'));
        $this->client->request('GET', '/clubs/club');
        self::assertSelectorTextSame('.phil-directory-related em', '(fermé)');

        $this->directory->close($club, null, self::admin());
        $this->client->request('GET', '/clubs');
        self::assertSelectorTextSame('ul.phil-directory em', '(fermé)');
        $this->client->request('GET', '/clubs/club');
        self::assertSelectorTextSame('p.phil-directory-closed', '(fermé)');

        $this->directory->addEditor($museum, 'grace', self::admin());
        $this->client->request('GET', $editors);
        self::assertInputValueSame('editors[closedOn]', '2026-11-02');
        self::assertStringContainsString('grace', $this->client->getCrawler()->filter('form')->html());
        $form = $this->client->getCrawler()->selectButton('Enregistrer')->form();
        unset($form['editors[closed]']);
        $this->client->submit($form);
        self::assertFalse($this->directory->listing($museum)->isClosed());
        self::assertNull($this->directory->listing($museum)->closedOn());
    }

    public function testThePageShowsHowToReachAListingWhenItsGenreSaysSo(): void
    {
        $address = ['country' => 'CA', 'addressLine1' => '1, rue <du> Cadran', 'locality' => 'Montréal', 'administrativeArea' => 'QC', 'postalCode' => 'H2X 1Y4'];
        $contact = [
            'organization' => 'Horlogium',
            'emails' => ['info@example.com'],
            'phones' => [['role' => 'voice', 'number' => '+15145550123']],
            'urls' => [['type' => KnownUrlType::class.'::Website', 'url' => 'https://www.example.com/horloges/']],
            'handles' => [['type' => KnownMessenger::class.'::Telegram', 'handle' => 'horlogium'], ['type' => KnownMessenger::class.'::Discord', 'handle' => 'horlogium']],
        ];
        $museum = $this->museum('a', []);
        $this->directory->edit($museum, 'fr', ['address' => $address, 'contact' => $contact], self::admin());
        $club = $this->directory->create('club', 'fr', ['excerptTitle' => 'Club', 'slug' => 'club', 'address' => $address, 'contact' => $contact], self::admin());

        $this->client->request('GET', '/musees/a');
        self::assertSame(['Pour joindre'], $this->texts('.phil-directory-contact h2'));
        self::assertSame(['1, rue <du> Cadran', 'Montréal QC H2X 1Y4'], array_map(trim(...), explode("\n", html_entity_decode(strip_tags(str_replace('<br>', "\n", $this->client->getCrawler()->filter('address')->html()))))));
        self::assertSame(['info@example.com', 'Téléphone +1 514-555-0123', 'example.com/horloges', 'Telegram @horlogium', 'Discord @horlogium'], $this->texts('.phil-directory-contact li'));
        self::assertSame([
            ['mailto:info@example.com', ''],
            ['tel:+1-514-555-0123', ''],
            ['https://www.example.com/horloges/', 'ugc nofollow noopener noreferrer'],
            ['https://t.me/horlogium', 'ugc nofollow noopener noreferrer'],
        ], $this->client->getCrawler()->filter('.phil-directory-contact a')->each(static fn (Crawler $link): array => [$link->attr('href'), $link->attr('rel', '')]));

        $this->client->request('GET', '/clubs/club');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.phil-directory-contact');
        self::assertStringNotContainsString('514', (string) $this->client->getResponse()->getContent());

        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/musees/'.$museum->resourceId.'/modifier');
        self::assertSelectorTextContains('#phil-directory-contact-notice', 'montre à tout le monde');
        $this->client->request('GET', '/clubs/'.$club->resourceId.'/modifier');
        self::assertSelectorTextContains('#phil-directory-contact-notice', 'ne montre ni');
    }

    public function testAListingWithoutMeansToReachItHasNoSectionForThem(): void
    {
        $museum = $this->museum('a', []);
        $this->client->request('GET', '/musees/a');
        self::assertSelectorNotExists('.phil-directory-contact');

        $this->directory->edit($museum, 'fr', ['contact' => ['organization' => 'Horlogium']], self::admin());
        $this->client->request('GET', '/musees/a');
        self::assertSelectorNotExists('.phil-directory-contact');

        $this->directory->edit($museum, 'fr', ['address' => ['country' => 'CA', 'locality' => 'Montréal']], self::admin());
        $this->client->request('GET', '/musees/a');
        self::assertSelectorExists('.phil-directory-contact address');
        self::assertSelectorNotExists('.phil-directory-contact ul');
    }

    public function testWhoSaysAListingIsClosed(): void
    {
        $reference = $this->directory->create('club', 'fr', ['excerptTitle' => 'Club'], new Actor('ada'));
        $this->directory->addEditor($reference, 'grace', new Actor('ada'));
        $message = 'Only the author of a listing and the administrators say whether it is closed.';
        $this->refused($message, fn () => $this->directory->close($reference, null, new Actor('grace')));
        $this->refused($message, fn () => $this->directory->reopen($reference, new Actor('grace')));
        $this->refused('A listing closes on a day that has come.', fn () => $this->directory->close($reference, new DateTimeImmutable('2027-01-01'), new Actor('ada')));

        $this->directory->close($reference, new DateTimeImmutable('2026-12-31'), new Actor('ada'));
        $this->manager->clear();
        self::assertSame('2026-12-31', $this->directory->listing($reference)->closedOn()?->format('Y-m-d'));
        $this->directory->reopen($reference, new Actor('ada'));
        $this->manager->clear();
        self::assertFalse($this->directory->listing($reference)->isClosed());
        self::assertSame('2026-12-30T12:00:00+00:00', $this->directory->listing($reference)->createdAt()?->format('c'));
    }

    /**
     * @param list<string> $categories
     */
    private function museum(string $slug, array $categories): ContentReference
    {
        return $this->directory->create('museum', 'fr', ['excerptTitle' => $slug, 'slug' => $slug, 'fields' => ['founded' => 1902], 'categories' => $categories], self::admin());
    }

    private function refused(?string $message, callable $action): void
    {
        try {
            $action();
        } catch (ListingRefused $listingRefused) {
            if (null !== $message) {
                self::assertSame($message, $listingRefused->getMessage());
            }

            return;
        }

        self::fail($message ?? 'Nothing was refused.');
    }

    /**
     * @return list<string>
     */
    private function texts(string $selector): array
    {
        return $this->client->getCrawler()->filter($selector)->each(static fn (Crawler $node): string => $node->text());
    }
}
