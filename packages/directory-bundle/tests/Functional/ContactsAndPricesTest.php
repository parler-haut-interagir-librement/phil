<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Import\ImportedListing;
use Phil\DirectoryBundle\Application\Import\ListingImporter;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\ValueObject\ListingContact;
use Phil\DirectoryBundle\Infrastructure\Form\ListingContactType;
use Phil\DirectoryBundle\Infrastructure\Form\PriceLineType;
use Phil\DirectoryBundle\Infrastructure\Http\DirectoryController;
use Phil\DirectoryBundle\Infrastructure\Money\LibraryGenrePrices;
use Phil\DirectoryBundle\Infrastructure\Money\PriceLine;
use Phil\IndexingConsent\Indexing;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The contact cards and the prices of a genre, from the form to the page, and who finds a new listing.
 */
#[CoversClass(Directory::class)]
#[CoversClass(DirectoryController::class)]
#[CoversClass(LibraryGenrePrices::class)]
#[CoversClass(ListingContact::class)]
#[CoversClass(ListingContactType::class)]
#[CoversClass(PriceLine::class)]
#[CoversClass(PriceLineType::class)]
final class ContactsAndPricesTest extends GenreDataTestCase
{
    public function testANewListingIsFoundOnlyByItsAddressUnlessItsGenreSaysOtherwise(): void
    {
        $person = $this->directory->create('person', 'fr', ['excerptTitle' => 'Ada', 'slug' => 'ada'], self::admin());
        $club = $this->directory->create('club', 'fr', ['excerptTitle' => 'Club', 'slug' => 'club'], self::admin());

        self::assertSame([Indexing::Unlisted, Indexing::Listed], [$this->directory->listing($person)->indexing(), $this->directory->listing($club)->indexing()]);
        self::assertSame([], $this->directory->published('person', 'fr'));
        self::assertCount(1, $this->directory->published('club', 'fr'));

        $this->client->request('GET', '/personnes/ada');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, noarchive');

        $this->directory->changeIndexing($person, Indexing::Listed, self::admin());
        self::assertCount(1, $this->directory->published('person', 'fr'));
    }

    public function testTheFormSaysThatTheListingIsNotListed(): void
    {
        $this->signIn('ada');
        $this->client->request('GET', '/personnes/ajouter');
        self::assertSelectorTextContains('.phil-directory-unlisted', "Seules les personnes qui ont l'adresse de la fiche la trouveront");
        self::assertSelectorNotExists('.phil-directory-unlisted a');
        $this->client->request('GET', '/clubs/ajouter');
        self::assertSelectorNotExists('.phil-directory-unlisted');

        $person = $this->directory->create('person', 'fr', ['excerptTitle' => 'Ada'], new Actor('ada'));
        $this->directory->addEditor($person, 'grace', new Actor('ada'));
        $this->client->request('GET', '/personnes/'.$person->resourceId.'/modifier');
        self::assertSame(['/personnes/'.$person->resourceId.'/redacteurs'], $this->client->getCrawler()->filter('.phil-directory-unlisted a')->extract(['href']));

        // An editor does not decide who finds it.
        $this->signIn('grace');
        $this->client->request('GET', '/personnes/'.$person->resourceId.'/modifier');
        self::assertSelectorExists('.phil-directory-unlisted');
        self::assertSelectorNotExists('.phil-directory-unlisted a');

        $this->directory->changeIndexing($person, Indexing::NotIndexed, new Actor('ada'));
        $this->client->request('GET', '/personnes/'.$person->resourceId.'/modifier');
        self::assertSelectorNotExists('.phil-directory-unlisted');
    }

    public function testAnImportedListingFollowsItsGenreUnlessItSaysWhoFindsIt(): void
    {
        $importer = $this->service(ListingImporter::class, ListingImporter::class);
        $report = $importer->import([
            new ImportedListing('p:1', 'person', ['fr' => ['excerptTitle' => 'Ada']]),
            new ImportedListing('p:2', 'person', ['fr' => ['excerptTitle' => 'Grace']], indexing: Indexing::Listed),
            new ImportedListing('c:1', 'club', ['fr' => ['excerptTitle' => 'Club']]),
        ]);

        self::assertSame([Indexing::Unlisted, Indexing::Listed, Indexing::Listed], array_map(fn (ContentReference $reference): Indexing => $this->directory->listing($reference)->indexing(), array_values($report->created)));
    }

    public function testSeveralCardsAreWrittenInTheOrderChosenAndOnlyThePublicOnesAreShown(): void
    {
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/personnes/ajouter');
        self::assertSame(['Carte 1'], $this->texts('.phil-directory-contact-entry > legend'));
        $form = $this->client->getCrawler()->selectButton('Enregistrer')->form();
        /** @var array{listing: array<string, mixed>} $values */
        $values = $form->getPhpValues();
        $values['listing']['excerptTitle'] = 'Festival';
        $values['listing']['slug'] = 'festival';
        $values['listing']['contacts'] = [
            0 => ['position' => '3', 'card' => ['title' => 'Trésorerie', 'emails' => ['argent@example.org']], 'account' => 'grace'],
            1 => ['position' => '2', 'card' => ['name' => 'Ada Lovelace', 'title' => 'Presse', 'emails' => ['presse@example.org'], 'phones' => [['role' => 'voice', 'number' => '+15145550123']]], 'public' => '1', 'account' => 'ada'],
            2 => ['position' => '', 'card' => ['name' => '', 'title' => ''], 'public' => '1', 'account' => ' '],
            3 => ['position' => '1', 'card' => ['name' => 'Alan'], 'public' => '1'],
            4 => ['position' => '4', 'card' => ['name' => 'Retirée'], 'remove' => '1'],
        ];
        $this->client->request('POST', '/personnes/ajouter', $values);
        self::assertResponseRedirects();
        $edit = (string) $this->client->getResponse()->headers->get('Location');
        $reference = ContentReference::of('listing', explode('/', $edit)[2]);
        $stored = $this->contacts($this->directory->draft($reference, 'fr'));
        self::assertSame([['Alan', null], ['Ada Lovelace', 'Presse'], [null, 'Trésorerie']], array_map(static fn (ListingContact $contact): array => [$contact->card->name, $contact->card->title], $stored));
        self::assertSame([[true, null], [true, 'ada'], [false, 'grace']], array_map(static fn (ListingContact $contact): array => [$contact->public, $contact->account], $stored));

        $this->client->request('GET', '/personnes/festival');
        self::assertSame(['Alan', 'Ada Lovelace, Presse'], $this->texts('.phil-directory-contacts h3'));
        self::assertSame(['mailto:presse@example.org', 'tel:+1-514-555-0123'], $this->client->getCrawler()->filter('.phil-directory-contacts a')->extract(['href']));
        self::assertStringNotContainsString('argent@example.org', (string) $this->client->getResponse()->getContent());

        // Nor does what an application reads of the page, where no card names an account.
        $read = $this->contacts($this->directory->find('person', 'festival', 'fr')->data ?? []);
        self::assertSame([['Alan', null], ['Ada Lovelace', null]], array_map(static fn (ListingContact $contact): array => [$contact->card->name, $contact->account], $read));
        self::assertCount(2, $this->contacts($this->directory->served($reference, 'fr') ?? []));

        // The form gives them back in their order, with an empty card after them.
        $this->client->request('GET', $edit);
        self::assertSame(['Carte 1', 'Carte 2', 'Carte 3', 'Carte 4'], $this->texts('.phil-directory-contact-entry > legend'));
        self::assertInputValueSame('listing[contacts][1][card][name]', 'Ada Lovelace');
        self::assertInputValueSame('listing[contacts][1][position]', '2');
        self::assertInputValueSame('listing[contacts][2][account]', 'grace');
        $this->client->submitForm('Enregistrer', ['listing[contacts][0][remove]' => true, 'listing[contacts][1][remove]' => true, 'listing[contacts][2][remove]' => true]);
        self::assertResponseRedirects();
        self::assertSame([], $this->directory->draft($reference, 'fr')['contacts']);
        $this->client->request('GET', '/personnes/festival');
        self::assertSelectorNotExists('.phil-directory-contacts');
    }

    public function testAListingWhoseCardsAreAllReservedHasNoSection(): void
    {
        $this->directory->create('person', 'fr', ['excerptTitle' => 'Ada', 'slug' => 'ada', 'contacts' => [['card' => ['name' => 'Ada']]]], self::admin());
        $this->client->request('GET', '/personnes/ada');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.phil-directory-contacts');
    }

    public function testWhatIsWrongInACardIsSaidOnItsField(): void
    {
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/personnes/ajouter');
        /** @var array{listing: array<string, mixed>} $values */
        $values = $this->client->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues();
        $values['listing']['excerptTitle'] = 'Festival';
        $values['listing']['contacts'] = [
            0 => ['position' => '1', 'card' => ['emails' => ['pas une adresse']]],
            1 => ['position' => '2', 'account' => 'grace'],
            2 => ['position' => '3', 'card' => ['name' => 'Ada'], 'account' => str_repeat('a', 256)],
        ];
        $this->client->request('POST', '/personnes/ajouter', $values);
        self::assertResponseStatusCodeSame(422);
        $entries = $this->client->getCrawler()->filter('.phil-directory-contact-entry');
        self::assertCount(3, $entries);
        self::assertCount(1, $entries->eq(0)->filter('li'));
        self::assertStringContainsString('Écrivez le nom de la personne', $entries->eq(1)->text());
        self::assertStringContainsString('Cet identifiant est trop long.', $entries->eq(2)->text());
    }

    public function testThePricesAreWrittenAndReadWithTheirCurrency(): void
    {
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/personnes/ajouter');
        self::assertSame(['Prix 1', 'Prix 2', 'Prix 3'], $this->texts('.phil-directory-price-entry > legend'));
        // Every field says what it is to a screen reader.
        self::assertSame(['Montant'], $this->texts('#'.$this->client->getCrawler()->filter('[name="listing[prices][0][amount][amount]"]')->attr('aria-labelledby')));
        self::assertSame('Devise', $this->client->getCrawler()->filter('[name="listing[prices][0][amount][currency]"]')->attr('aria-label'));

        $this->client->submitForm('Enregistrer', [
            'listing[excerptTitle]' => 'Festival',
            'listing[slug]' => 'festival',
            'listing[prices][0][position]' => '2',
            'listing[prices][0][label]' => 'Enfant',
            'listing[prices][0][free]' => true,
            'listing[prices][0][note]' => 'Moins de 12 ans',
            'listing[prices][1][position]' => '1',
            'listing[prices][1][label]' => 'Adulte',
            'listing[prices][1][amount][amount]' => '25,5',
            'listing[prices][1][amount][currency]' => 'USD',
        ]);
        self::assertResponseRedirects();
        $edit = (string) $this->client->getResponse()->headers->get('Location');
        $reference = ContentReference::of('listing', explode('/', $edit)[2]);
        self::assertSame([
            ['label' => 'Adulte', 'free' => false, 'amount' => '25.50', 'currency' => 'USD', 'note' => null],
            ['label' => 'Enfant', 'free' => true, 'amount' => null, 'currency' => null, 'note' => 'Moins de 12 ans'],
        ], $this->directory->draft($reference, 'fr')['prices']);

        $this->client->request('GET', '/personnes/festival');
        self::assertSelectorTextSame('.phil-directory-prices h2', 'Prix');
        self::assertSame(['Adulte', 'Enfant'], $this->texts('.phil-directory-prices dt'));
        self::assertSame(['25,50 $US', 'Gratuit', 'Moins de 12 ans'], array_map(static fn (string $text): string => (string) preg_replace('/\s/u', ' ', $text), $this->texts('.phil-directory-prices dd')));

        // A currency the site no longer offers stays the one of its amount.
        $this->directory->edit($reference, 'fr', ['prices' => [['label' => 'Adulte', 'amount' => '20', 'currency' => 'EUR']]], self::admin());
        $this->client->request('GET', $edit);
        self::assertSame(['CAD', 'USD', 'EUR'], $this->client->getCrawler()->filter('[name="listing[prices][0][amount][currency]"] option')->extract(['value']));
        self::assertSame(['CAD', 'USD'], $this->client->getCrawler()->filter('[name="listing[prices][1][amount][currency]"] option')->extract(['value']));
        $this->client->submitForm('Enregistrer');
        self::assertSame([['label' => 'Adulte', 'free' => false, 'amount' => '20.00', 'currency' => 'EUR', 'note' => null]], $this->directory->draft($reference, 'fr')['prices']);

        $this->client->request('GET', $edit);
        $this->client->submitForm('Enregistrer', ['listing[prices][0][remove]' => true]);
        $this->client->request('GET', '/personnes/festival');
        self::assertSelectorNotExists('.phil-directory-prices');
    }

    public function testWhatIsWrongInAPriceIsSaidOnItsField(): void
    {
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/personnes/ajouter');
        /** @var array{listing: array<string, mixed>} $values */
        $values = $this->client->getCrawler()->selectButton('Enregistrer')->form()->getPhpValues();
        $values['listing']['excerptTitle'] = 'Festival';
        $cad = static fn (string $amount): array => ['amount' => $amount, 'currency' => 'CAD'];
        $values['listing']['prices'] = [
            0 => ['label' => '', 'amount' => $cad('5')],
            1 => ['label' => 'Étudiant', 'amount' => $cad('')],
            2 => ['label' => 'Membre', 'amount' => $cad('0')],
            3 => ['label' => 'Porte', 'amount' => $cad('10'), 'free' => '1'],
            4 => ['label' => 'Rabais', 'amount' => $cad('-1')],
            5 => ['label' => str_repeat('é', 256), 'amount' => $cad('1'), 'note' => str_repeat('é', 256)],
            6 => ['label' => 'Famille', 'amount' => $cad('abc')],
            7 => ['free' => '1'],
        ];
        $this->client->request('POST', '/personnes/ajouter', $values);
        self::assertResponseStatusCodeSame(422);
        $errors = $this->client->getCrawler()->filter('.phil-directory-price-entry')->each(static fn (Crawler $entry): array => $entry->filter('li')->each(static fn (Crawler $error): string => $error->text()));
        $amount = 'Écrivez un montant plus grand que zéro, ou cochez « Gratuit ».';
        self::assertSame([
            ["Dites à qui ou à quoi ce prix s'applique."],
            [$amount],
            [$amount],
            ['Ce prix a un montant : effacez-le, ou décochez « Gratuit ».'],
            [$amount],
            ['Ce texte compte au plus 255 caractères.', 'Ce texte compte au plus 255 caractères.'],
            ['Cette valeur n’est pas un montant valide.'],
            ["Dites à qui ou à quoi ce prix s'applique."],
        ], $errors);
    }

    public function testAGenreWithoutCardsNorPricesRefusesThem(): void
    {
        foreach ([
            'The listings of the genre "club" have no contact cards.' => ['contacts' => [['card' => ['name' => 'Ada']]]],
            'The listings of the genre "club" have no prices.' => ['prices' => [['label' => 'Adulte', 'free' => true]]],
        ] as $message => $data) {
            try {
                $this->directory->create('club', 'fr', $data, self::admin());
                self::fail($message);
            } catch (ListingRefused $refused) {
                self::assertSame($message, $refused->getMessage());
            }
        }

        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/clubs/ajouter');
        self::assertSelectorNotExists('[name^="listing[contacts]"], [name^="listing[prices]"]');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<ListingContact>
     */
    private function contacts(array $data): array
    {
        self::assertIsArray($data['contacts'] ?? null);

        return ListingContact::list($data['contacts']);
    }

    /**
     * @return list<string>
     */
    private function texts(string $selector): array
    {
        return $this->client->getCrawler()->filter($selector)->each(static fn (Crawler $node): string => $node->text());
    }
}
