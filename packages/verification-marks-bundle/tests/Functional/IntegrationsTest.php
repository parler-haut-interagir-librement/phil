<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Functional;

use DateTimeImmutable;
use Override;
use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\OrganizationsBundle\Domain\Model\Organization;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationName;
use Phil\Slug\Slug;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Infrastructure\DependencyInjection\VerificationMarksServices;
use Phil\VerificationMarksBundle\Infrastructure\Organizations\OrganizationsBundleNames;
use Phil\VerificationMarksBundle\Infrastructure\Twig\VerificationMarksExtension;
use Phil\VerificationMarksBundle\Infrastructure\WellKnown\ProofFileDocument;
use Phil\VerificationMarksBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;

/**
 * The bundle beside phil/well-known-bundle and phil/organizations-bundle, in an application that replaces
 * `_marks.html.twig`.
 */
#[CoversClass(ProofFileDocument::class)]
#[CoversClass(OrganizationsBundleNames::class)]
#[CoversClass(VerificationMarksExtension::class)]
#[CoversClass(VerificationMarksServices::class)]
final class IntegrationsTest extends WebTestCase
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
        $this->client = self::createClient(['environment' => 'integrations']);
        $this->client->disableReboot();

        $kernel = $this->client->getKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
    }

    public function testTheProofFileOfThisSiteIsServed(): void
    {
        $this->client->request('GET', '/.well-known/verification-mark.txt');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=utf-8');
        self::assertSame("verification-mark=0123456789abcdef0123456789abcdef\n", $this->client->getResponse()->getContent());
    }

    public function testTheApplicationsMarksShowTheOrganizationByItsName(): void
    {
        $organizations = self::getContainer()->get(OrganizationStore::class);
        self::assertInstanceOf(OrganizationStore::class, $organizations);
        $organizations->saveOrganization(Organization::create(OrganizationId::fromString('o1'), OrganizationName::fromString('Les Amis du Livre'), Slug::fromString('amis'), new DateTimeImmutable('2026-06-01 10:00:00 UTC')));
        $kernel = $this->client->getKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->marks()->recognizeMember('verifier', new SubjectRef('member', 'ada'), new SubjectRef('organization', 'o1'));

        $this->client->request('GET', '/login');
        $this->client->request('POST', '/login', ['_username' => 'ada', '_password' => 'x']);
        $this->client->request('GET', '/verification/');

        self::assertSelectorTextSame('p.app-mark', 'Les Amis du Livre');
        self::assertSelectorNotExists('li.phil-verification-mark');

        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        self::assertSame('1|no', $twig->createTemplate("{{ verification_marks('member', 'ada')|length }}|{{ is_automated_account('member', 'ada') ? 'yes' : 'no' }}")->render());
    }
}
