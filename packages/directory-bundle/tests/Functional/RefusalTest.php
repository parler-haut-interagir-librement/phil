<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use Closure;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Event\DraftRefused;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineUserErasure;
use Phil\DirectoryBundle\Infrastructure\Http\DirectoryController;
use Phil\DirectoryBundle\Infrastructure\Privacy\DirectoryPrivacy;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\EventDispatcher\Debug\TraceableEventDispatcher;

/**
 * What an administrator answers to a draft, and what its author answers to time.
 */
#[CoversClass(Directory::class)]
#[CoversClass(DirectoryController::class)]
#[CoversClass(ListingDimension::class)]
#[CoversClass(DirectoryPrivacy::class)]
#[CoversClass(DoctrineUserErasure::class)]
final class RefusalTest extends DirectoryTestCase
{
    public function testTheAuthorReadsWhyADraftIsRefusedUntilItChanges(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->directory->edit($listing, 'fr', ['excerptTitle' => 'ZEBRE!!!'], new Actor('ada'));
        $base = '/balados/'.$listing->resourceId;

        $this->signIn('ada');
        $this->client->request('GET', $base.'/historique');
        self::assertSelectorNotExists('form[name="refuse"]');
        $refused = [];
        $this->get('event_dispatcher', TraceableEventDispatcher::class)->addListener(DraftRefused::class, static function (DraftRefused $event) use (&$refused): void {
            $refused[] = [$event->listing->resourceId, $event->locale];
        });
        $this->client->request('POST', $base.'/refuser', ['refuse' => ['reason' => 'Non.']]);
        self::assertResponseStatusCodeSame(403);

        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', $base.'/historique');
        self::assertSelectorTextSame('label[for="refuse_reason"]', "Pourquoi cette version n'est pas publiée");
        $this->client->submitForm('Refuser cette version');
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['Écrivez quelques mots.'], $this->texts('form[name="refuse"] ul li'));
        $this->client->submitForm('Refuser cette version', ['refuse[reason]' => 'Sans majuscules, <em>merci</em>.']);
        self::assertResponseRedirects($base.'/historique');
        self::assertSame([[$listing->resourceId, 'fr']], $refused);

        $this->signIn('ada');

        foreach (['/historique', '/modifier'] as $page) {
            $this->client->request('GET', $base.$page);
            self::assertSelectorTextContains('.phil-directory-refusal', 'Sans majuscules, <em>merci</em>.');
            self::assertStringNotContainsString('admin', $this->client->getCrawler()->filter('.phil-directory-refusal')->text());
        }

        $this->client->request('GET', '/balados/zebre');
        self::assertSelectorTextSame('h1', 'Zebre', 'What is online stays.');
        self::assertStringNotContainsString('majuscules', (string) $this->client->getResponse()->getContent());

        $export = $this->get('test.directory_privacy', DirectoryPrivacy::class)->export(DataSubject::fromString('ada'));
        self::assertIsArray($export['versions']);
        self::assertContains('Sans majuscules, <em>merci</em>.', array_column($export['versions'], 'refusal'));

        $this->client->request('GET', $base.'/modifier');
        $this->client->submitForm('Enregistrer', ['listing[excerptTitle]' => 'Zèbre']);
        $this->client->followRedirect();
        self::assertSelectorNotExists('.phil-directory-refusal');
        self::assertNull($this->directory->refusal($listing, 'fr'));
    }

    public function testAPublicationForgetsTheRefusal(): void
    {
        $listing = $this->directory->create('podcast', 'fr', ['excerptTitle' => 'Zèbre', 'slug' => 'zebre'], new Actor('ada'));
        $admin = new Actor('admin', admin: true);
        $this->directory->refuse($listing, 'fr', 'Trop court.', $admin);
        self::assertSame('Trop court.', $this->directory->refusal($listing, 'fr')?->reason);

        $this->directory->publish($listing, 'fr', $admin);

        self::assertNull($this->directory->refusal($listing, 'fr'));
        self::assertEquals(0, $this->manager->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_directory_listing_dimension WHERE refusal_reason IS NOT NULL OR refused_at IS NOT NULL'));

        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('POST', '/balados/'.$listing->resourceId.'/refuser', ['refuse' => ['reason' => 'Trop tard.']]);
        self::assertResponseRedirects('/balados/'.$listing->resourceId.'/historique');

        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('No draft of this listing waits');
        $this->directory->refuse($listing, 'fr', 'Trop tard.', $admin);
    }

    public function testAnErasedAuthorTakesTheReasonAway(): void
    {
        $listing = $this->directory->create('podcast', 'fr', ['excerptTitle' => 'Zèbre', 'slug' => 'zebre'], new Actor('ada'));
        $this->directory->refuse($listing, 'fr', 'Ada, ce texte est trop court.', new Actor('admin', admin: true));
        $this->directory->eraseUser('ada');

        self::assertNull($this->directory->refusal($listing, 'fr'));
    }

    public function testOnlyAnAdministratorRefuses(): void
    {
        $listing = $this->directory->create('podcast', 'fr', ['excerptTitle' => 'Zèbre'], new Actor('ada'));
        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('Only an administrator refuses');
        $this->directory->refuse($listing, 'fr', 'Non.', new Actor('ada'));
    }

    public function testWhoWritesAListingConfirmsIt(): void
    {
        $listing = $this->published('ada', 'zebre');
        $base = '/balados/'.$listing->resourceId;
        $this->client->request('GET', '/balados/zebre');
        self::assertSelectorNotExists('.phil-directory-confirmed');
        $this->signIn('grace');
        $this->client->request('POST', $base.'/confirmer', ['confirm' => ['confirm' => '1']]);
        self::assertResponseStatusCodeSame(403);

        $this->signIn('ada');
        $this->client->request('POST', $base.'/confirmer');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', $base.'/modifier');
        self::assertSelectorTextContains('form[name="confirm"]', "Personne n'a encore confirmé");
        $this->client->submitForm('Tout est à jour');
        self::assertResponseRedirects($base.'/modifier');

        $date = $this->directory->listing($listing)->confirmedAt()?->format('Y-m-d');
        self::assertNotNull($date);
        $this->client->request('GET', '/balados/zebre');
        self::assertSelectorTextSame('.phil-directory-confirmed', 'Confirmée le '.$date.'.');

        $this->expectException(ListingRefused::class);
        $this->directory->confirm($listing, new Actor('grace'));
    }

    public function testADraftNeverPublishedIsNotConfirmed(): void
    {
        $listing = $this->directory->create('podcast', 'fr', ['excerptTitle' => 'Zèbre'], new Actor('ada'));
        $this->signIn('ada');
        $this->client->request('GET', '/balados/'.$listing->resourceId.'/modifier');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[name="confirm"]');
    }

    public function testADirectoryWithoutEventsRefusesAsWell(): void
    {
        $listing = $this->directory->create('podcast', 'fr', ['excerptTitle' => 'Zèbre', 'slug' => 'zebre'], new Actor('ada'));
        $silence = Closure::bind(fn (): Directory => clone ($this, ['events' => null]), $this->directory, Directory::class);
        self::assertInstanceOf(Closure::class, $silence);
        $silent = $silence();
        self::assertInstanceOf(Directory::class, $silent);

        $silent->refuse($listing, 'fr', 'Trop court.', new Actor('admin', admin: true));

        self::assertSame('Trop court.', $this->directory->refusal($listing, 'fr')?->reason);
    }

    public function testTheErasureOfAPersonForgetsWhyTheirDraftWasRefused(): void
    {
        $listing = $this->directory->create('podcast', 'fr', ['excerptTitle' => 'Zèbre', 'slug' => 'zebre'], new Actor('ada'));
        $this->directory->refuse($listing, 'fr', 'Ada écrit trop.', new Actor('admin', admin: true));

        $this->directory->eraseUser('ada');

        $this->manager->clear();
        self::assertNull($this->directory->refusal($listing, 'fr'));
    }
}
