<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Functional;

use Override;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\VerificationMarksBundle\Infrastructure\DependencyInjection\VerificationMarksServices;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\DbalVerificationMarksStore;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksSchemaListener;
use Phil\VerificationMarksBundle\Infrastructure\Http\MarksController;
use Phil\VerificationMarksBundle\Infrastructure\Http\VerifierController;
use Phil\VerificationMarksBundle\Infrastructure\Routing\RouteProfileAddresses;
use Phil\VerificationMarksBundle\Infrastructure\WellKnown\ProofFileDocument;
use Phil\VerificationMarksBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle in an application: its tables from the ORM's schema, its translated templates, and its forms posted as a
 * browser without JavaScript posts them. No test reaches the network: a site address that is an IP is refused before
 * any read, and the DNS is the test's.
 */
#[CoversClass(MarksController::class)]
#[CoversClass(VerifierController::class)]
#[CoversClass(DbalVerificationMarksStore::class)]
#[CoversClass(VerificationMarksSchemaListener::class)]
#[CoversClass(VerificationMarksServices::class)]
#[CoversClass(RequirementsPass::class)]
#[CoversClass(RouteProfileAddresses::class)]
final class VerificationPagesTest extends WebTestCase
{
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
    }

    public function testTheSchemaOfTheOrmHoldsTheTables(): void
    {
        self::assertTrue($this->kernel()->connection()->createSchemaManager()->tablesExist(['phil_verification_marks', 'phil_verification_challenges']));
    }

    public function testAVisitorIsSentToSignIn(): void
    {
        $this->client->request('GET', '/verification/');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testTheAccountDeclaredAutomatedThenTakenOff(): void
    {
        $this->signIn('ada');
        $this->client->request('GET', '/verification/');
        $this->client->submitForm('Mark this account as automated');

        self::assertResponseRedirects('/verification/', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('li.phil-verification-mark', 'Automated account');
        self::assertTrue($this->kernel()->marks()->isAutomated(new SubjectRef('member', 'ada')));

        $this->client->submitForm('Take it off', ['reason' => 'A person writes now.']);

        self::assertResponseRedirects('/verification/', 303);
        self::assertFalse($this->kernel()->marks()->isAutomated(new SubjectRef('member', 'ada')));
    }

    public function testADomainProvenByItsRecord(): void
    {
        $this->signIn('ada');
        $this->client->request('GET', '/verification/');
        $this->client->submitForm('Get the value', ['domain' => 'example.org']);

        self::assertResponseRedirects('/verification/domain/example.org', 303);
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Prove example.org');
        $value = $crawler->filter('dd code')->eq(2)->text();
        self::assertStringStartsWith('verification-mark=', $value);

        $this->kernel()->dns()->set('_verification-mark.example.org', [$value]);
        // The file is not fetched when the record holds the value: no request leaves the test.

        $this->client->submitForm('Check the domain');

        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('li.phil-verification-mark', 'Domain proven: example.org');
        self::assertTrue($this->kernel()->marks()->has(new SubjectRef('member', 'ada'), Kind::Domain));
    }

    public function testAPrivateSiteIsNeverRead(): void
    {
        $this->signIn('ada');
        $this->client->request('GET', '/verification/');
        $this->client->submitForm('Check the link', ['site' => 'http://127.0.0.1/me']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'The site or the domain could not be read.');
    }

    public function testAVerifierGrantsAMark(): void
    {
        $this->signIn('verifier');
        $this->client->request('GET', '/verification/verify');
        $this->client->submitForm('Grant the mark', ['member' => 'ada', 'statement' => 'Author of the book']);

        self::assertResponseRedirects('/verification/verify?done=granted', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'The mark was granted.');

        $this->signIn('ada');
        $this->client->request('GET', '/verification/');

        self::assertSelectorTextContains('li.phil-verification-mark', 'Author of the book, confirmed by verifier');
    }

    public function testAMemberNotTrustedIsRefused(): void
    {
        $this->signIn('ada');
        $this->client->request('GET', '/verification/verify');
        $this->client->submitForm('Grant the mark', ['member' => 'ada', 'statement' => 'Author of the book']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAMemberSignedInWithoutARecentProofIsAskedToSignInAgain(): void
    {
        $this->client->loginUser(new InMemoryUser('verifier', 'x', ['ROLE_USER']));
        $this->client->request('GET', '/verification/verify');
        $this->client->submitForm('Grant the mark', ['member' => 'ada', 'statement' => 'Author of the book']);

        self::assertResponseRedirects('http://localhost/login');
        self::assertSame([], $this->kernel()->marks()->historyOf(new SubjectRef('member', 'ada')));
        self::assertFalse($this->kernel()->getContainer()->has(ProofFileDocument::class));
    }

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
