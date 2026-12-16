<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Functional;

use Override;
use Phil\AgeGateBundle\Application\AgeCheck;
use Phil\AgeGateBundle\Infrastructure\DependencyInjection\AgeGateServices;
use Phil\AgeGateBundle\Infrastructure\DependencyInjection\RequirementsPass;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationController;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationGuard;
use Phil\AgeGateBundle\Infrastructure\Security\AgeGateVoter;
use Phil\AgeGateBundle\Infrastructure\Session\SessionAgeSignalStore;
use Phil\AgeGateBundle\Infrastructure\Twig\AgeGateExtension;
use Phil\AgeGateBundle\Infrastructure\Twig\AgeGateFormExtension;
use Phil\AgeGateBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The bundle in an application: a gated page shows the form, the answer posted as a browser posts it opens or refuses
 * the page for the rest of the visit, and the voter answers is_granted().
 */
#[CoversClass(AgeCheck::class)]
#[CoversClass(AgeGateServices::class)]
#[CoversClass(RequirementsPass::class)]
#[CoversClass(DeclarationController::class)]
#[CoversClass(DeclarationGuard::class)]
#[CoversClass(AgeGateVoter::class)]
#[CoversClass(SessionAgeSignalStore::class)]
#[CoversClass(AgeGateExtension::class)]
#[CoversClass(AgeGateFormExtension::class)]
final class AgeGatePagesTest extends WebTestCase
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
    }

    public function testATableForEveryoneOpensWithoutAQuestionNorASession(): void
    {
        $page = $this->client->request('GET', '/tables/0');

        self::assertResponseIsSuccessful();
        self::assertSame('The table opens.', $page->filter('#content')->text());
        self::assertCount(0, $this->client->getCookieJar()->all());
    }

    public function testTheVisitorAnswersOnceAndTheAnswerStandsForTheVisit(): void
    {
        $page = $this->client->request('GET', '/tables/18?seats=4');
        $labels = $page->filter('form label')->each(static fn (Crawler $label): string => $label->text());

        self::assertSame(['Under 13', '13', '14 to 15', '16 to 17', '18 and over'], $labels);

        $form = $page->selectButton('Continue')->form();
        $form['age_bracket'] = '16-17';
        $this->client->submit($form);

        self::assertResponseRedirects('/tables/18?seats=4', 303);
        self::assertSame('This table is not open to you.', $this->client->followRedirect()->filter('#refused')->text());
        self::assertSame('The table opens.', $this->client->request('GET', '/tables/16')->filter('#content')->text());

        $this->client->request('POST', '/age/declaration', ['age_bracket' => '18+', '_token' => (string) $page->filter('input[name=_token]')->attr('value')]);

        self::assertResponseRedirects('/', 303);
        self::assertCount(1, $this->client->request('GET', '/tables/18')->filter('#refused'));
    }

    public function testTheVoterOpensOnlyWhatTheAnswerReaches(): void
    {
        $this->client->request('GET', '/locked/14');

        self::assertResponseStatusCodeSame(403);

        $form = $this->client->request('GET', '/tables/14')->selectButton('Continue')->form();
        $form['age_bracket'] = '14-15';
        $this->client->submit($form);
        $this->client->request('GET', '/locked/14');

        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/locked/16');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAForgedAnswerIsRefused(): void
    {
        $this->client->request('POST', '/age/declaration', ['age_bracket' => '18+', '_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, $this->client->request('GET', '/tables/18')->filter('form'));
    }
}
