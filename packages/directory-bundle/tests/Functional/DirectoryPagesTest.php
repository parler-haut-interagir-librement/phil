<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use Closure;
use Phil\ContentBundle\Application\Publication\PublishedContent;
use Phil\ContentBundle\Domain\Exception\TransitionRefused;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\ListingVersion;
use Phil\DirectoryBundle\Application\RelatedLookup;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Infrastructure\Http\DirectoryController;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionParameter;

/**
 * What the forms of a listing offer and change.
 */
#[CoversClass(Directory::class)]
#[CoversClass(DirectoryController::class)]
final class DirectoryPagesTest extends DirectoryTestCase
{
    public function testTheAuthorNamesAndRemovesEditors(): void
    {
        $listing = $this->published('ada', 'zebre');
        $page = '/balados/'.$listing->resourceId.'/redacteurs';
        $this->signIn('ada');
        $this->client->request('GET', $page);
        self::assertSelectorExists('a[href="/balados/'.$listing->resourceId.'/modifier"]');
        $this->client->submitForm('Enregistrer', ['editors[add]' => ' grace ']);
        self::assertResponseRedirects($page);
        $this->client->request('GET', $page);
        $this->client->submitForm('Enregistrer', ['editors[add]' => 'bob']);
        self::assertSame(['grace', 'bob'], $this->directory->listing($listing)->editors());

        $this->client->request('GET', $page);
        $this->client->submitForm('Enregistrer', ['editors[remove]' => ['grace']]);
        self::assertResponseRedirects($page);
        $this->manager->clear();
        self::assertSame(['bob'], $this->directory->listing($listing)->editors());
    }

    public function testAListingIsNotRelatedToItself(): void
    {
        $first = $this->published('ada', 'premiere', genre: 'season_2');
        $this->published('ada', 'suite', genre: 'season_2');
        $this->signIn('ada');
        $this->client->request('GET', '/saison-2/'.$first->resourceId.'/modifier');

        self::assertSame(['Suite'], $this->texts('select[name="listing[related][follows][]"] option'));
    }

    public function testARelatedListingIsNamedAsItIsPublished(): void
    {
        $forest = $this->published('ada', 'foret', genre: 'larp_site');
        $saga = $this->published('ada', 'saga', ['related' => ['played_at' => [$forest->resourceId]]], 'larp');
        $this->directory->edit($forest, 'fr', ['excerptTitle' => 'Brouillon'], new Actor('ada'));
        $this->signIn('ada');
        $this->client->request('GET', '/gn/'.$saga->resourceId.'/modifier');

        self::assertSame(['Foret'], $this->texts('select[name="listing[related][played_at][]"] option'));
    }

    public function testARelatedListingWithoutAnAddressIsLeftOut(): void
    {
        $forest = $this->published('ada', 'foret', genre: 'larp_site');
        $admin = new Actor('admin', admin: true);
        $this->directory->create('larp', 'fr', ['excerptTitle' => 'Sans adresse', 'related' => ['played_at' => [$forest->resourceId]]], $admin);

        self::assertSame([], $this->directory->related($forest, 'fr'));
    }

    public function testTheHistoryNamesEachVersion(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->directory->edit($listing, 'fr', ['excerptTitle' => 'Abeille'], new Actor('ada'));

        self::assertSame(['Abeille', 'Zebre'], array_map(static fn (ListingVersion $version): ?string => $version->title, $this->directory->history($listing, 'fr')));
    }

    public function testAPublicationIsAskedByItsForm(): void
    {
        $listing = $this->directory->create('podcast', 'fr', ['excerptTitle' => 'Zèbre', 'slug' => 'zebre'], new Actor('ada'));
        $this->signIn('admin', 'ROLE_ADMIN');

        foreach ([[], ['publish' => ['confirm' => '1', 'other' => '1']]] as $fields) {
            $this->client->request('POST', '/balados/'.$listing->resourceId.'/publier', $fields);
            self::assertResponseStatusCodeSame(403);
        }

        self::assertFalse($this->directory->isOnline($listing, 'fr'));
    }

    public function testAFilterThatIsNoTextIsLeftOut(): void
    {
        $this->client->request('GET', '/balados?category[]=x');
        self::assertResponseIsSuccessful();
        self::assertSame(50, new ReflectionParameter([DirectoryController::class, '__construct'], 'pageSize')->getDefaultValue(), 'Without a configuration.');
        self::assertFalse(new ReflectionParameter([Directory::class, '__construct'], 'publishEveryChange')->getDefaultValue());
    }

    public function testARelationNoLongerDeclaredIsDroppedAndThoseAfterItAreChecked(): void
    {
        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('The directory has no listing nowhere.');
        $this->directory->create('larp', 'fr', ['excerptTitle' => 'Saga', 'slug' => 'saga', 'related' => ['gone' => ['x'], 'played_at' => ['nowhere']]], new Actor('ada'));
    }

    public function testAnAuthorDoesNotPublish(): void
    {
        $listing = $this->directory->create('podcast', 'fr', ['excerptTitle' => 'Zèbre', 'slug' => 'zebre'], new Actor('ada'));
        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('Only an administrator publishes a listing.');
        $this->directory->publish($listing, 'fr', new Actor('ada'));
    }

    public function testAListingWithNothingWaitingIsNotPublishedAgain(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->expectException(TransitionRefused::class);
        $this->directory->publish($listing, 'fr', new Actor('admin', admin: true));
    }

    public function testAListThatFillsItsPageHasNoNextOne(): void
    {
        $this->published('ada', 'abeille');
        $this->published('ada', 'zebre');
        $this->client->request('GET', '/balados');

        self::assertSame(['Abeille', 'Zebre'], $this->texts('ul.phil-directory a'));
        self::assertSelectorNotExists('a[rel="next"]');
    }

    public function testAnAddressThatCannotBeWrittenIsRefusedByTheForm(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->signIn('ada');

        foreach (['/balados/ajouter', '/balados/'.$listing->resourceId.'/modifier'] as $page) {
            $this->client->request('GET', $page);
            $this->client->submitForm('Enregistrer', ['listing[excerptTitle]' => 'Zèbre', 'listing[slug]' => 'Pas une adresse']);
            self::assertResponseStatusCodeSame(422);
            self::assertCount(1, $this->texts('form ul li'));
        }
    }

    public function testTheDraftOfAnUnknownListingIsRefused(): void
    {
        $this->expectException(ListingRefused::class);
        $this->directory->draft(ContentReference::of(Directory::RESOURCE_KEY, '00000000-0000-7000-8000-000000000000'), 'fr');
    }

    public function testTheRelationsFollowTheGenresAsTheyAreNow(): void
    {
        $forest = $this->published('ada', 'foret', genre: 'larp_site');
        $saga = $this->published('ada', 'saga', ['related' => ['played_at' => [$forest->resourceId]]], 'larp');
        self::assertCount(1, $this->directory->related($saga, 'fr'));

        $this->manager->getConnection()->executeStatement("UPDATE phil_directory_listing SET genre = 'podcast' WHERE genre = 'larp_site'");
        self::assertSame([], $this->directory->related($saga, 'fr'));
        $this->manager->getConnection()->executeStatement('UPDATE phil_directory_listing SET genre = NULL');
        $this->manager->clear();
        self::assertSame([], $this->directory->related($saga, 'fr'));
    }

    /**
     * The rows a lookup reads are of every locale: the row published in this one decides.
     */
    public function testAListingWhosePublishedRowNamesAnotherIsLeftOut(): void
    {
        $forest = $this->published('ada', 'foret', genre: 'larp_site');
        $other = $this->published('ada', 'abeille', genre: 'larp');
        $saga = $this->published('ada', 'saga', ['related' => ['played_at' => [$forest->resourceId]]], 'larp');
        $lookup = self::createStub(RelatedLookup::class);
        $lookup->method('pointingAt')->willReturnCallback(static fn (string $genre, string $relation): array => 'played_at' === $relation ? [$other->resourceId, $saga->resourceId] : []);
        $wide = Closure::bind(fn (): Directory => clone($this, ['relatedLookup' => $lookup]), $this->directory, Directory::class);
        self::assertInstanceOf(Closure::class, $wide);
        $directory = $wide();
        self::assertInstanceOf(Directory::class, $directory);

        $related = $directory->related($forest, 'fr');

        self::assertCount(1, $related);
        self::assertSame(['Saga'], array_map(static fn (PublishedContent $listing): string => $listing->title(), $related[0]->listings));
    }

    public function testNobodyWritesAListingWithoutSigningIn(): void
    {
        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('Only someone signed in writes a listing.');
        $this->directory->create('podcast', 'fr', ['excerptTitle' => 'Zèbre', 'slug' => 'zebre'], new Actor(null));
    }
}
