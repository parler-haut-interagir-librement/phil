<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Functional;

use Override;
use Phil\DevTools\Testing\QueryBudget;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection\OwnershipTransferServices;
use Phil\OwnershipTransferBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalOwnershipTransferStore;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferSchemaListener;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Access;
use Phil\OwnershipTransferBundle\Infrastructure\Http\OfferController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\ResourceController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\TransferGuard;
use Phil\OwnershipTransferBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle in an application: its table from the ORM's schema, its translated templates, its forms posted as a
 * browser without JavaScript posts them, and Symfony's sudo mode sending a member whose session is not fresh to sign in
 * again, then back to the page.
 */
#[CoversClass(OfferController::class)]
#[CoversClass(ResourceController::class)]
#[CoversClass(Access::class)]
#[CoversClass(TransferGuard::class)]
#[CoversClass(DbalOwnershipTransferStore::class)]
#[CoversClass(OwnershipTransferSchemaListener::class)]
#[CoversClass(OwnershipTransferServices::class)]
#[CoversClass(RequirementsPass::class)]
final class OwnershipPagesTest extends WebTestCase
{
    use QueryBudget;

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->kernel()->resetDatabase();
        $this->kernel()->owners()->own(new ResourceRef('page', 'p1'), 'ada');
    }

    public function testTheSchemaOfTheOrmHoldsTheTable(): void
    {
        self::assertTrue($this->kernel()->connection()->createSchemaManager()->tablesExist(['phil_ownership_transfers']));
    }

    public function testASessionThatIsNotFreshSignsInAgainBeforeAnOffer(): void
    {
        $this->client->loginUser(new InMemoryUser('ada', 'x', ['ROLE_USER']));

        $this->client->request('GET', '/transfers/resource/page/p1');

        self::assertResponseRedirects('http://localhost/login');

        $this->client->request('POST', '/login', ['_username' => 'ada', '_password' => 'x']);

        self::assertResponseRedirects('http://localhost/transfers/resource/page/p1');

        $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Hand over page:p1');
    }

    public function testAnOfferMadeAcceptedAndSeenInTheHistory(): void
    {
        $this->signIn('ada');
        $this->client->request('GET', '/transfers/resource/page/p1');
        $this->client->submitForm('Offer the ownership', ['recipient' => 'bob', 'kept_role' => 'editor']);

        self::assertResponseRedirects('/transfers/resource/page/p1', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('section', 'Offered to bob');

        $this->signIn('bob');
        $crawler = $this->client->request('GET', '/transfers/');
        self::assertSelectorTextContains('section', 'from ada');
        $this->client->click($crawler->selectLink('page:p1')->link());
        $this->client->submitForm('Accept the ownership');

        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('dl', 'Accepted');
        self::assertSame('bob', $this->kernel()->owners()->ownerOf(new ResourceRef('page', 'p1')));
        self::assertSame('editor', $this->kernel()->owners()->roleOf(new ResourceRef('page', 'p1'), 'ada'));
    }

    public function testTheOffersReadAFixedNumberOfQueries(): void
    {
        $this->signIn('ada');

        foreach (range(1, 5) as $number) {
            $this->kernel()->owners()->own(new ResourceRef('page', 'p'.$number), 'ada');
            $this->client->request('GET', '/transfers/resource/page/p'.$number);
            $this->client->submitForm('Offer the ownership', ['recipient' => 'bob']);
        }

        $this->signIn('bob');
        $offers = $this->assertQueryBudget(2, fn (): Crawler => $this->client->request('GET', '/transfers/'));

        self::assertCount(5, $offers->filter('a:contains("page:p")'));
    }

    public function testTheAdministratorForces(): void
    {
        $this->signIn('admin');
        $this->client->request('GET', '/transfers/resource/page/p1/force');
        $this->client->submitForm('Move the ownership', ['recipient' => 'bob', 'reason' => 'Asked by the group.']);

        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('dl', 'Asked by the group.');
        self::assertSame('bob', $this->kernel()->owners()->ownerOf(new ResourceRef('page', 'p1')));
    }

    public function testARoleNoLongerAllowedIsToldToTheRecipient(): void
    {
        $this->signIn('ada');
        $this->client->request('GET', '/transfers/resource/page/p1');
        $this->client->submitForm('Offer the ownership', ['recipient' => 'bob', 'kept_role' => 'editor']);
        $this->kernel()->connection()->executeStatement("UPDATE phil_ownership_transfers SET kept_role = 'owner'");

        $this->signIn('bob');
        $crawler = $this->client->request('GET', '/transfers/');
        $this->client->click($crawler->selectLink('page:p1')->link());
        $this->client->submitForm('Accept the ownership');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'The role promised to the current owner is no longer allowed.');
        self::assertSame('ada', $this->kernel()->owners()->ownerOf(new ResourceRef('page', 'p1')));
    }

    public function testAnotherMemberIsRefused(): void
    {
        $this->signIn('bob');
        $this->client->request('GET', '/transfers/resource/page/p1');

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * Signs the member in through the form, which leaves the proof the sudo mode reads.
     */
    private function signIn(string $member): void
    {
        $this->client->request('GET', '/login');
        $this->client->request('POST', '/login', ['_username' => $member, '_password' => 'x']);
    }

    private function kernel(): TestKernel
    {
        $kernel = $this->client->getKernel();
        $this->assertInstanceOf(TestKernel::class, $kernel);

        return $kernel;
    }
}
