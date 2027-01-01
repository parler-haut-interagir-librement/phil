<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Functional;

use DateTimeImmutable;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Infrastructure\Doctrine\DoctrineContentTransaction;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Claim\ClaimObstacle;
use Phil\DirectoryBundle\Application\Claim\Claims;
use Phil\DirectoryBundle\Application\Event\ClaimDecided;
use Phil\DirectoryBundle\Application\Event\ListingClaimed;
use Phil\DirectoryBundle\Domain\Enum\ClaimRole;
use Phil\DirectoryBundle\Domain\Enum\ClaimStatus;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\Repository\ClaimRepository;
use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Domain\ValueObject\Words;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineClaimRepository;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineUserErasure;
use Phil\DirectoryBundle\Infrastructure\Form\ClaimDecisionType;
use Phil\DirectoryBundle\Infrastructure\Form\WordsType;
use Phil\DirectoryBundle\Infrastructure\Http\ClaimController;
use Phil\DirectoryBundle\Infrastructure\Privacy\DirectoryPrivacy;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\Debug\TraceableEventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(ClaimController::class)]
#[CoversClass(Claims::class)]
#[CoversClass(Listing::class)]
#[CoversClass(ListingClaim::class)]
#[CoversClass(DoctrineClaimRepository::class)]
#[CoversClass(ClaimDecisionType::class)]
#[CoversClass(WordsType::class)]
#[CoversClass(DirectoryPrivacy::class)]
#[CoversClass(DoctrineUserErasure::class)]
final class ClaimTest extends DirectoryTestCase
{
    public function testAPersonClaimsAListingAndBecomesAnEditor(): void
    {
        $listing = $this->published('ada', 'zebre');
        $page = '/balados/'.$listing->resourceId.'/demander';
        $this->client->request('GET', '/balados/zebre');
        self::assertSelectorNotExists('a[href="'.$page.'"]');
        $this->client->request('GET', $page);
        self::assertResponseStatusCodeSame(403);

        $this->signIn('grace');
        $this->client->request('GET', '/balados/zebre');
        $this->client->clickLink("C'est ma fiche");
        self::assertResponseIsSuccessful();
        self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSelectorTextSame('h1', 'Demander la fiche « Zebre »');
        self::assertSelectorNotExists('.phil-directory-refusal');
        self::assertSelectorTextSame('label[for="claim_proof"]', 'Ce qui montre que cette fiche est la vôtre');
        $this->client->submitForm('Envoyer la demande', ['claim[proof]' => '  ']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['Écrivez quelques mots.'], $this->texts('form ul li'));
        $this->client->submitForm('Envoyer la demande', ['claim[proof]' => str_repeat('é', 2001)]);
        self::assertSame(['Ce texte compte au plus 2000 caractères.'], $this->texts('form ul li'));
        $this->client->submitForm('Envoyer la demande', ['claim[proof]' => "J'anime <b>ce</b> balado.\nVoir la page."]);
        self::assertResponseRedirects($page);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.phil-directory-claim-proof', "J'anime <b>ce</b> balado.");
        self::assertSelectorNotExists('textarea');
        $this->client->request('GET', '/balados/demandes');
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->directory->listing($listing)->editors(), 'Nothing is given before an administrator answers.');

        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/balados/demandes');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h2', 'Zebre');
        self::assertSelectorExists('form[name^="decision_"]');
        self::assertSelectorExists('input[type="radio"][value="editor"][checked]');
        self::assertContains('Rédactrice de la fiche', $this->texts('.phil-directory-claim label'));
        self::assertSelectorTextContains('.phil-directory-claim', 'Demandée par grace');
        $this->client->submitForm('Accepter');
        self::assertResponseRedirects('/balados/demandes');
        $this->client->followRedirect();
        self::assertSelectorNotExists('.phil-directory-claim');
        self::assertSelectorTextContains('body', "Aucune demande n'attend.");

        $this->manager->clear();
        self::assertSame(['ada', ['grace']], [$this->directory->listing($listing)->author(), $this->directory->listing($listing)->editors()]);
        $this->signIn('grace');
        $this->client->request('GET', '/balados/zebre');
        self::assertSelectorNotExists('a[href="'.$page.'"]');
        $this->client->request('GET', $page);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Vous écrivez déjà cette fiche.');
        $this->client->request('GET', '/balados/'.$listing->resourceId.'/modifier');
        self::assertResponseIsSuccessful();
    }

    public function testAnAdministratorMakesThePersonTheOwner(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'La preuve', new Actor('grace'));
        $this->signIn('admin', 'ROLE_ADMIN');
        $crawler = $this->client->request('GET', '/balados/demandes');
        $form = $crawler->selectButton('Accepter')->form();
        $form->setValues([$form->getName().'[role]' => 'owner']);

        $this->client->submit($form);
        self::assertResponseRedirects('/balados/demandes');

        $this->manager->clear();
        self::assertSame(['grace', ['ada']], [$this->directory->listing($listing)->author(), $this->directory->listing($listing)->editors()]);
    }

    public function testARefusalGivesItsReasonAndThePersonAsksAgain(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'La preuve', new Actor('grace'));
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/balados/demandes');
        $this->client->submitForm('Refuser');
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['Écrivez quelques mots.'], $this->texts('form ul li'));
        $form = $this->client->getCrawler()->selectButton('Refuser')->form();
        $form->setValues([$form->getName().'[reason]' => 'Aucune trace de vous.']);

        $this->client->submit($form);
        self::assertResponseRedirects('/balados/demandes');

        $this->manager->clear();
        $claim = $this->claims()->of($listing, new Actor('grace'));
        self::assertSame([ClaimStatus::Refused, 'Aucune trace de vous.', null], [$claim?->status(), $claim?->reason(), $claim?->proof()], 'The proof goes once it has served.');
        self::assertSame([], $this->directory->listing($listing)->editors());

        $this->signIn('grace');
        $this->client->request('GET', '/balados/'.$listing->resourceId.'/demander');
        self::assertSelectorTextContains('.phil-directory-refusal', 'Aucune trace de vous.');
        $this->client->submitForm('Envoyer la demande', ['claim[proof]' => 'Voici une page.']);
        $this->client->followRedirect();
        self::assertSelectorNotExists('.phil-directory-refusal');
        $this->client->submitForm('Retirer ma demande');
        self::assertResponseRedirects();
        self::assertNull($this->claims()->of($listing, new Actor('grace')));
    }

    public function testAClaimIsRefusedToWhoMayNotAsk(): void
    {
        $listing = $this->published('ada', 'zebre');
        $claims = $this->claims();
        self::assertSame(ClaimObstacle::Writes, $claims->obstacle($listing, new Actor('ada')));
        self::assertNull($claims->obstacle($listing, new Actor('grace')));
        $claims->ask($listing, 'fr', 'Une', new Actor('grace'));
        self::assertSame(ClaimObstacle::Waits, $claims->obstacle($listing, new Actor('grace')));
        self::assertNull($claims->obstacle($listing, new Actor('Grace')), 'Another person.');
        $claims->ask($this->published('ada', 'abeille'), 'fr', 'Deux', new Actor('grace'));
        $third = $this->published('ada', 'cigale');
        self::assertSame(ClaimObstacle::TooMany, $claims->obstacle($third, new Actor('grace')));
        self::assertNull($claims->obstacle($third, new Actor('eve')), 'The claims of another person do not count.');
        self::assertSame(['Une', 'Deux'], array_map(static fn (ListingClaim $claim): ?string => $claim->proof(), $claims->waiting('podcast')));

        $this->signIn('grace');
        $this->client->request('GET', '/balados/'.$third->resourceId.'/demander');
        self::assertSelectorTextContains('body', 'Plusieurs de vos demandes attendent déjà.');
        $this->client->request('POST', '/balados/'.$third->resourceId.'/demander', ['claim' => ['proof' => 'Trois']]);
        self::assertNull($claims->of($third, new Actor('grace')));

        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('may not claim the listing now: too_many');
        $claims->ask($third, 'fr', 'Trois', new Actor('grace'));
    }

    public function testAListingThatIsNotOnlineIsNotFound(): void
    {
        $draft = $this->directory->create('podcast', 'fr', ['excerptTitle' => 'Secret', 'slug' => 'secret'], new Actor('ada'));
        $hidden = $this->published('ada', 'cache');
        $this->directory->moderate($hidden, hidden: true);
        $site = $this->published('ada', 'le-bois', genre: 'larp_site');
        $this->signIn('grace');

        foreach ([$draft->resourceId, $hidden->resourceId, $site->resourceId, '00000000-0000-7000-8000-000000000000'] as $id) {
            $this->client->request('GET', '/balados/'.$id.'/demander');
            self::assertResponseStatusCodeSame(404);
        }

        $this->client->request('GET', '/terrains/'.$site->resourceId.'/demander');
        self::assertResponseStatusCodeSame(404, 'A genre takes claims when its configuration says so.');

        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('The directory has no listing');
        $this->claims()->ask($draft, 'fr', 'Une preuve', new Actor('grace'));
    }

    /**
     * @param non-empty-string $message
     */
    #[TestWith([null, 'Only someone signed in'])]
    #[TestWith([' ', '1 to 255 bytes'])]
    public function testWhoClaimsIsNamed(?string $user, string $message): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains($message);
        $this->claims()->ask($listing, 'fr', 'Une preuve', new Actor($user));
    }

    public function testAClaimIsDecidedOnce(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'Une preuve', new Actor('grace'));
        $claim = $this->claims()->waiting('podcast')[0];
        self::assertSame([], $this->claims()->waiting('larp'));
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/balados/demandes');
        $this->claims()->refuse($claim->id(), 'Non.', new Actor('other', admin: true));

        $this->client->submitForm('Accepter');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'Un autre administrateur a déjà répondu à cette demande.');
        self::assertSame([], $this->directory->listing($listing)->editors());
        $this->client->request('GET', '/balados/demandes/'.$claim->id()->toString());
        self::assertResponseRedirects('/balados/demandes');
        $this->client->request('GET', '/balados/demandes/00000000-0000-7000-8000-000000000000');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAListingWithAllItsEditorsTakesNoMore(): void
    {
        $listing = $this->published('ada', 'zebre');

        foreach (range(1, Listing::MAX_EDITORS) as $number) {
            $this->directory->addEditor($listing, 'editor'.$number, new Actor('ada'));
        }

        $this->claims()->ask($listing, 'fr', 'Une preuve', new Actor('grace'));
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/balados/demandes');
        $this->client->submitForm('Accepter');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'autant de rédacteurs');
        self::assertSelectorExists('.phil-directory-claim', 'It still waits.');
        self::assertTrue($this->claims()->of($listing, new Actor('grace'))?->isPending());
    }

    public function testOnlyAnAdministratorDecides(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'Une preuve', new Actor('grace'));
        $claim = $this->claims()->waiting('podcast')[0]->id();
        $this->signIn('ada');
        $this->client->request('POST', '/balados/demandes/'.$claim->toString());
        self::assertResponseStatusCodeSame(403);

        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('Only an administrator decides a claim.');
        $this->claims()->accept($claim, ClaimRole::Owner, new Actor('ada'));
    }

    public function testAClaimNobodyMadeIsNotWithdrawn(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->expectException(ListingRefused::class);
        $this->claims()->withdraw($listing, new Actor('grace'));
    }

    public function testAnUnknownClaimIsRefused(): void
    {
        $this->expectException(ListingRefused::class);
        $this->claims()->find(ClaimId::generate());
    }

    public function testAPrivacyRequestGivesAndDeletesTheClaims(): void
    {
        $privacy = $this->get('test.directory_privacy', DirectoryPrivacy::class);
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'Ma preuve', new Actor('grace'));
        $this->claims()->ask($listing, 'fr', 'Une autre', new Actor('Grace'));

        $export = $privacy->export(DataSubject::fromString('grace'));
        self::assertSame(['claims'], array_keys($export));
        self::assertIsArray($export['claims']);
        self::assertCount(1, $export['claims']);
        self::assertIsArray($export['claims'][0]);
        $claim = $this->claims()->of($listing, new Actor('grace'));
        self::assertInstanceOf(ListingClaim::class, $claim);
        $asked = $claim->askedAt()->format('c');
        self::assertSame(['listing' => $listing->resourceId, 'status' => 'pending', 'askedAt' => $asked, 'decidedAt' => null, 'proof' => 'Ma preuve', 'reason' => null], $export['claims'][0]);

        $this->claims()->refuse($claim->id(), 'Non.', new Actor('admin', admin: true));
        $this->claims()->ask($this->published('ada', 'abeille'), 'fr', 'Une preuve', new Actor('grace'));
        $connection = $this->manager->getConnection();
        $connection->executeStatement('CREATE TEMPORARY TABLE kept AS SELECT * FROM phil_directory_claim');
        $connection->executeStatement('DELETE FROM phil_directory_claim');
        $connection->executeStatement('INSERT INTO phil_directory_claim SELECT * FROM kept ORDER BY id DESC');

        $claims = $privacy->export(DataSubject::fromString('grace'))['claims'];
        self::assertIsArray($claims);
        self::assertSame(['refused', 'pending'], array_column($claims, 'status'), 'The oldest first.');
        self::assertIsArray($claims[0]);
        self::assertSame(['listing' => $listing->resourceId, 'status' => 'refused', 'askedAt' => $asked, 'decidedAt' => $claim->decidedAt()?->format('c'), 'proof' => null, 'reason' => 'Non.'], $claims[0]);

        $privacy->erase(DataSubject::fromString('grace'));
        self::assertSame(['Grace'], $this->manager->getConnection()->fetchFirstColumn('SELECT claimant FROM phil_directory_claim'));
        self::assertSame(1, $this->directory->eraseUser('Grace'));
    }

    public function testAClaimIsAskedAgainOnceAnsweredOnly(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'Une preuve', new Actor('grace'));
        $claim = $this->claims()->waiting('podcast')[0];

        $this->expectException(ListingRefused::class);
        $claim->askAgain(Words::of('Encore'), $claim->askedAt());
    }

    public function testEachClaimOfThePageHasItsOwnForm(): void
    {
        foreach (['abeille', 'zebre'] as $slug) {
            $this->claims()->ask($this->published('ada', $slug), 'fr', 'Une preuve', new Actor('grace'));
        }

        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/balados/demandes');
        $this->client->submitForm('Refuser');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['Écrivez quelques mots.'], $this->texts('form ul li'));
        $names = array_map(static fn (ListingClaim $claim): string => 'decision_'.$claim->id()->toString(), $this->claims()->waiting('podcast'));
        self::assertSame($names, $this->client->getCrawler()->filter('.phil-directory-claim form')->each(static fn (Crawler $form): string => (string) $form->attr('name')));
    }

    public function testTheApplicationHearsOfTheClaims(): void
    {
        $heard = [];
        $events = $this->get('event_dispatcher', TraceableEventDispatcher::class);
        $events->addListener(ListingClaimed::class, static function (ListingClaimed $event) use (&$heard): void {
            $heard[] = [$event->claim->toString(), $event->listing->toString()];
        });
        $events->addListener(ClaimDecided::class, static function (ClaimDecided $event) use (&$heard): void {
            $heard[] = [$event->claim->toString(), $event->listing->toString(), $event->status];
        });
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'Une preuve', new Actor('grace'));
        $claim = $this->claims()->waiting('podcast')[0]->id();
        $this->claims()->accept($claim, ClaimRole::Editor, new Actor('admin', admin: true));

        self::assertSame([[$claim->toString(), $listing->resourceId], [$claim->toString(), $listing->resourceId, ClaimStatus::Accepted]], $heard);
    }

    /**
     * The answer another administrator wrote since this process read the claim, its listing being locked first.
     */
    public function testAnAnswerWrittenMeanwhileIsReadUnderTheLock(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'Une preuve', new Actor('grace'));
        $claim = $this->claims()->waiting('podcast')[0];
        $roots = $this->createMock(ContentRootRepository::class);
        $roots->expects(self::once())->method('lock')->willReturnCallback(function (): void {
            $this->manager->getConnection()->executeStatement("UPDATE phil_directory_claim SET status = 'refused'");
        });
        $claims = new Claims($this->directory, new DoctrineClaimRepository($this->manager), $roots, new DoctrineContentTransaction($this->manager), new MockClock(), new EventDispatcher(), 3);

        try {
            $claims->accept($claim->id(), ClaimRole::Editor, new Actor('admin', admin: true));
            self::fail('The claim was refused.');
        } catch (ListingRefused $listingRefused) {
            self::assertSame('This claim is already decided.', $listingRefused->getMessage());
        }

        $this->manager->clear();
        self::assertSame([], $this->directory->listing($listing)->editors());
    }

    public function testThePageOfTheClaimsHoldsTheFiftyOldest(): void
    {
        $listing = $this->directory->listing($this->published('ada', 'zebre'))->id();

        foreach (range(1, 51) as $number) {
            $this->manager->persist(new ListingClaim($listing, 'person'.$number, Words::of('Une preuve'), new DateTimeImmutable('2027-01-01')->modify('-'.$number.' days')));
        }

        $this->manager->flush();
        $waiting = $this->claims()->waiting('podcast');

        self::assertCount(50, $waiting);
        self::assertSame('person51', $waiting[0]->claimant());
    }

    /**
     * Two requests of a person at once: neither sees the claim of the other before it writes.
     */
    public function testAClaimWrittenMeanwhileIsRefused(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'Une preuve', new Actor('grace'));
        $blind = self::createStub(ClaimRepository::class);
        $blind->method('of')->willReturn(null);
        $blind->method('add')->willReturnCallback($this->manager->persist(...));
        $claims = new Claims(
            $this->directory,
            $blind,
            self::createStub(ContentRootRepository::class),
            new DoctrineContentTransaction($this->manager),
            new MockClock(),
            new EventDispatcher(),
            3,
        );

        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('This person claimed the listing in the meantime.');
        $claims->ask($listing, 'fr', 'Une autre', new Actor('grace'));
    }

    private function claims(): Claims
    {
        return $this->get(Claims::class, Claims::class);
    }
}
