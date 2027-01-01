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
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;
use Phil\DirectoryBundle\Domain\ValueObject\Words;
use Phil\DirectoryBundle\Infrastructure\Console\PurgeClaimsCommand;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineClaimRepository;
use Phil\DirectoryBundle\Infrastructure\Doctrine\DoctrineUserErasure;
use Phil\DirectoryBundle\Infrastructure\Form\ClaimDecisionType;
use Phil\DirectoryBundle\Infrastructure\Form\WordsType;
use Phil\DirectoryBundle\Infrastructure\Http\ClaimController;
use Phil\DirectoryBundle\Infrastructure\Privacy\DirectoryPrivacy;
use Phil\DirectoryBundle\Tests\Fixture\HeardEvents;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpKernel\KernelInterface;

#[CoversClass(ClaimController::class)]
#[CoversClass(Claims::class)]
#[CoversClass(Listing::class)]
#[CoversClass(ListingClaim::class)]
#[CoversClass(DoctrineClaimRepository::class)]
#[CoversClass(ClaimDecisionType::class)]
#[CoversClass(WordsType::class)]
#[CoversClass(DirectoryPrivacy::class)]
#[CoversClass(PurgeClaimsCommand::class)]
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

    /**
     * @param list<string> $editors
     */
    #[TestWith(['editor', ['ada']])]
    #[TestWith(['removed', []])]
    public function testAnAdministratorMakesThePersonTheOwnerAndSaysWhatBecomesOfTheAuthor(string $former, array $editors): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'La preuve', new Actor('grace'));
        $this->signIn('admin', 'ROLE_ADMIN');
        $crawler = $this->client->request('GET', '/balados/demandes');
        $form = $crawler->selectButton('Accepter')->form();
        self::assertSelectorNotExists('input[name$="[former_author]"][checked]', 'Nothing is chosen for the administrator.');
        self::assertSelectorNotExists('input[name$="[former_author]"][required]', 'The browser lets a refusal go.');
        self::assertSelectorTextContains('.phil-directory-claim', "Si elle devient propriétaire, l'auteur actuel, ada");
        $form->setValues([$form->getName().'[role]' => 'owner']);

        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(["Choisissez ce que devient l'auteur actuel."], $this->texts('form ul li'));
        self::assertTrue($this->claims()->of($listing, new Actor('grace'))?->isPending());
        $form = $this->client->getCrawler()->selectButton('Accepter')->form();
        $form->setValues([$form->getName().'[former_author]' => $former]);

        $this->client->submit($form);
        self::assertResponseRedirects('/balados/demandes');

        $this->manager->clear();
        self::assertSame(['grace', $editors], [$this->directory->listing($listing)->author(), $this->directory->listing($listing)->editors()]);
    }

    public function testAListingWithoutAnAuthorAsksNothingAboutThem(): void
    {
        $listing = $this->published('ada', 'zebre');
        $this->directory->eraseUser('ada');
        $this->claims()->ask($listing, 'fr', 'La preuve', new Actor('grace'));
        $this->signIn('admin', 'ROLE_ADMIN');
        $crawler = $this->client->request('GET', '/balados/demandes');
        self::assertSelectorNotExists('input[name$="[former_author]"]');
        $form = $crawler->selectButton('Accepter')->form();
        $form->setValues([$form->getName().'[role]' => 'owner']);

        $this->client->submit($form);

        self::assertResponseRedirects('/balados/demandes');
        self::assertSame('grace', $this->directory->listing($listing)->author());
    }

    public function testTheProofIsReadByTheAdministratorsUntilItsPeriodEnds(): void
    {
        $clock = new MockClock('2027-02-27 12:00 UTC');
        $claims = $this->claimsAt($clock);
        $admin = new Actor('admin', admin: true);
        $zebre = $this->published('ada', 'zebre');
        $abeille = $this->published('ada', 'abeille');
        $claims->ask($zebre, 'fr', 'Ma <b>preuve</b>', new Actor('grace'));
        $claims->ask($abeille, 'fr', 'Une autre', new Actor('grace'));
        $claims->refuse($claims->waiting('podcast')[0]->id(), 'Aucune trace.', $admin);

        $clock->modify('+1 day');
        $claims->accept($claims->waiting('podcast')[0]->id(), ClaimRole::Editor, $admin);
        self::assertSame(['Une autre', 'Ma <b>preuve</b>'], $this->proofs($claims->answered('podcast')), 'The latest first.');
        self::assertSame([], $claims->answered('larp'));

        // Six months before 29, 30 and 31 August is no day of February: nothing goes early.
        $clock->modify('2027-08-27 11:59:59 UTC');
        self::assertSame(0, $claims->forgetAnswered());
        self::assertCount(2, $claims->answered('podcast'));
        $clock->modify('2027-08-27 12:00 UTC');
        self::assertSame(['Une autre'], $this->proofs($claims->answered('podcast')), 'Not shown any longer, purged or not.');
        self::assertSame(1, $claims->forgetAnswered());
        self::assertSame(0, $claims->forgetAnswered());

        $this->manager->clear();
        $claim = $claims->of($zebre, new Actor('grace'));
        self::assertSame([ClaimStatus::Refused, '2027-02-27', null, null], [$claim?->status(), $claim?->decidedAt()?->format('Y-m-d'), $claim?->proof(), $claim?->reason()]);
        self::assertSame('Une autre', $claims->of($abeille, new Actor('grace'))?->proof());

        $this->signIn('grace');
        $this->client->request('GET', '/balados/'.$zebre->resourceId.'/demander');
        self::assertSelectorTextSame('.phil-directory-refusal', 'Demande refusée le 2027-02-27');
    }

    public function testAProofIsNotForgottenEarlyAtTheEndOfAMonth(): void
    {
        $clock = new MockClock('2027-03-01 12:00 UTC');
        $claims = $this->claimsAt($clock);
        $claims->ask($this->published('ada', 'zebre'), 'fr', 'La preuve', new Actor('grace'));
        $claims->refuse($claims->waiting('podcast')[0]->id(), 'Non.', new Actor('admin', admin: true));

        $clock->modify('2027-08-31 23:00 UTC');
        self::assertSame(0, $claims->forgetAnswered());
        $clock->modify('2027-09-01 12:00 UTC');
        self::assertSame(1, $claims->forgetAnswered());
    }

    public function testTheCommandForgetsTheProofsAndLeavesTheClaimsThatWait(): void
    {
        $zebre = $this->published('ada', 'zebre');
        $claims = $this->claimsAt(new MockClock('2020-01-01'));
        $claims->ask($zebre, 'fr', 'La vieille preuve', new Actor('grace'));
        $claims->refuse($claims->waiting('podcast')[0]->id(), 'Non.', new Actor('admin', admin: true));
        $claims->ask($zebre, 'fr', 'Elle attend depuis longtemps', new Actor('eve'));
        self::assertInstanceOf(KernelInterface::class, self::$kernel);
        $command = new CommandTester(new Application(self::$kernel)->find('phil:directory:purge-claims'));

        self::assertSame(0, $command->execute([]));

        self::assertStringContainsString('1 claim proofs deleted.', $command->getDisplay());
        $this->manager->clear();
        self::assertNull($this->claims()->of($zebre, new Actor('grace'))?->proof());
        self::assertSame('Elle attend depuis longtemps', $this->claims()->of($zebre, new Actor('eve'))?->proof());
    }

    public function testAskingAgainKeepsTheFormerClaimAndItsProof(): void
    {
        $listing = $this->published('ada', 'zebre');
        $clock = new MockClock('2027-01-01 12:00 UTC');
        $claims = $this->claimsAt($clock);

        foreach ([1, 2] as $number) {
            $claims->ask($listing, 'fr', 'Preuve '.$number, new Actor('grace'));
            $claims->refuse($claims->waiting('podcast')[0]->id(), 'Non '.$number, new Actor('admin', admin: true));
            $clock->modify('+1 day');
        }

        $claims->ask($listing, 'fr', 'Preuve 3', new Actor('grace'));
        self::assertSame('Preuve 3', $claims->of($listing, new Actor('grace'))?->proof());
        self::assertSame(['Preuve 2', 'Preuve 1'], $this->proofs($claims->answered('podcast')));

        $claims->withdraw($listing, new Actor('grace'));
        self::assertSame('Non 2', $claims->of($listing, new Actor('grace'))?->reason(), 'Only the claim that waited is taken back.');
        self::assertSame(2, $this->directory->eraseUser('grace'));
        self::assertSame([], $claims->answered('podcast'));
    }

    public function testThePageOfTheClaimsShowsThoseAnswered(): void
    {
        $listing = $this->published('ada', 'zebre');
        $admin = new Actor('admin', admin: true);
        $this->signIn('admin', 'ROLE_ADMIN');
        $this->client->request('GET', '/balados/demandes');
        self::assertSelectorNotExists('.phil-directory-claims-answered');

        foreach (['grace', 'eve'] as $user) {
            $this->claims()->ask($listing, 'fr', 'Ma <b>preuve</b>', new Actor($user));
        }

        $this->claims()->refuse($this->claims()->waiting('podcast')[0]->id(), 'Aucune trace.', $admin);
        $this->claims()->accept($this->claims()->waiting('podcast')[0]->id(), ClaimRole::Editor, $admin);
        $this->client->request('GET', '/balados/demandes');

        self::assertSelectorTextSame('.phil-directory-claims-answered h2', 'Demandes répondues');
        self::assertSelectorTextContains('.phil-directory-claims-answered', '6 mois');
        self::assertSelectorCount(2, '.phil-directory-claims-answered li');
        $page = implode(' ', $this->texts('.phil-directory-claims-answered li'));
        self::assertStringContainsString('Ma <b>preuve</b>', $page);
        self::assertStringContainsString('Demandée par grace', $page);
        self::assertStringContainsString('Refusée le ', $page);
        self::assertStringContainsString('Aucune trace.', $page);
        self::assertStringContainsString('Acceptée le ', $page);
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
        self::assertSame([ClaimStatus::Refused, 'Aucune trace de vous.', 'La preuve'], [$claim?->status(), $claim?->reason(), $claim?->proof()]);
        self::assertSame([], $this->directory->listing($listing)->editors());

        $this->signIn('grace');
        $this->client->request('GET', '/balados/'.$listing->resourceId.'/demander');
        self::assertSelectorTextContains('.phil-directory-refusal', 'Aucune trace de vous.');
        self::assertSelectorTextContains('#claim_proof_help', 'effacé 6 mois après la réponse');
        $this->client->submitForm('Envoyer la demande', ['claim[proof]' => 'Voici une page.']);
        $this->client->followRedirect();
        self::assertSelectorNotExists('.phil-directory-refusal');
        $this->client->submitForm('Retirer ma demande');
        self::assertResponseRedirects();
        self::assertFalse($this->claims()->of($listing, new Actor('grace'))?->isPending(), 'The refusal stays.');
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
        self::assertSame(['listing' => $listing->resourceId, 'status' => 'refused', 'askedAt' => $asked, 'decidedAt' => $claim->decidedAt()?->format('c'), 'proof' => 'Ma preuve', 'reason' => 'Non.'], $claims[0]);

        $privacy->erase(DataSubject::fromString('grace'));
        self::assertSame(['Grace'], $this->manager->getConnection()->fetchFirstColumn('SELECT claimant FROM phil_directory_claim'));
        self::assertSame(1, $this->directory->eraseUser('Grace'));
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
        $listing = $this->published('ada', 'zebre');
        $this->claims()->ask($listing, 'fr', 'Une preuve', new Actor('grace'));
        $claim = $this->claims()->waiting('podcast')[0]->id();
        $this->claims()->accept($claim, ClaimRole::Editor, new Actor('admin', admin: true));

        self::assertEquals([new ListingClaimed($claim, ListingId::fromString($listing->resourceId)), new ClaimDecided($claim, ListingId::fromString($listing->resourceId), ClaimStatus::Accepted)], $this->get(HeardEvents::class, HeardEvents::class)->events);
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
        $claims = new Claims($this->directory, new DoctrineClaimRepository($this->manager), $roots, new DoctrineContentTransaction($this->manager), new MockClock(), new EventDispatcher(), 3, 6);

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
            6,
        );

        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('This person claimed the listing in the meantime.');
        $claims->ask($listing, 'fr', 'Une autre', new Actor('grace'));
    }

    private function claimsAt(MockClock $clock): Claims
    {
        return new Claims($this->directory, new DoctrineClaimRepository($this->manager), $this->get('test.content_roots', ContentRootRepository::class), new DoctrineContentTransaction($this->manager), $clock, new EventDispatcher(), 3, 6);
    }

    /**
     * @param list<ListingClaim> $claims
     *
     * @return list<string|null>
     */
    private function proofs(array $claims): array
    {
        return array_map(static fn (ListingClaim $claim): ?string => $claim->proof(), $claims);
    }

    private function claims(): Claims
    {
        return $this->get(Claims::class, Claims::class);
    }
}
