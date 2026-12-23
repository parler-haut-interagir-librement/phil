<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\FormsBundle\PhilFormsBundle;
use Phil\FormsBundle\Tests\Functional\App\TestKernel;
use Phil\FormsBundle\Tests\Unit\Fixtures\Forms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The page in an application whose forms are protected from CSRF, sessions enabled: its token is stateless whatever the
 * application's own list, and each trap of that protection the documentation names answers as it says.
 */
#[CoversClass(PhilFormsBundle::class)]
final class StatelessCsrfTest extends KernelTestCase
{
    private const string INVALID = 'Le jeton CSRF est invalide. Veuillez renvoyer le formulaire.';

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }

        self::bootKernel(['environment' => TestKernel::CSRF]);
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $entityManager->persist(Forms::registration());
        $entityManager->flush();
    }

    public function testThePageStartsNoSessionAndCarriesNoSecret(): void
    {
        $request = Request::create('/forms/inscription');
        $response = $this->handle($request);

        self::assertMatchesRegularExpression('/<input type="hidden" id="phil_form__token" name="phil_form\[_token\]" data-controller="csrf-protection"[^>]* value="csrf-token"/', (string) $response->getContent());
        self::assertFalse($request->hasSession() && $request->getSession()->isStarted(), 'a token kept in the session would start one');
        self::assertSame([], $response->headers->getCookies());
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('requests')]
    public function testTheOriginOfTheRequestDecides(bool $accepted, array $server, string $token = 'csrf-token'): void
    {
        $response = $this->handle(Request::create('https://site.example/forms/inscription', 'POST', ['phil_form' => ['_token' => $token]], server: $server));

        self::assertSame(422, $response->getStatusCode(), 'an empty form is refused either way: only the reason counts');
        $content = html_entity_decode((string) $response->getContent());
        self::assertSame(!$accepted, str_contains($content, self::INVALID), $content);
    }

    /**
     * @return iterable<string, array{0: bool, 1: array<string, string>, 2?: string}>
     */
    public static function requests(): iterable
    {
        yield 'the page itself' => [true, ['HTTP_SEC_FETCH_SITE' => 'same-origin']];
        yield 'an older browser, by the origin' => [true, ['HTTP_ORIGIN' => 'https://site.example']];
        yield 'an older browser, by the referrer' => [true, ['HTTP_REFERER' => 'https://site.example/page']];
        yield 'another site' => [false, ['HTTP_SEC_FETCH_SITE' => 'cross-site']];
        yield 'another subdomain of the site' => [false, ['HTTP_SEC_FETCH_SITE' => 'same-site', 'HTTP_ORIGIN' => 'https://site.example']];
        yield 'an origin of another scheme, as behind a proxy that hides it' => [false, ['HTTP_ORIGIN' => 'http://site.example']];
        yield 'a page under no-referrer, whose origin is null' => [false, ['HTTP_ORIGIN' => 'null']];
        yield 'a client that names no origin, such as a functional test' => [false, []];
        yield 'a token of the session, from a page kept in a cache' => [false, ['HTTP_SEC_FETCH_SITE' => 'same-origin'], 'too-short'];
    }

    private function handle(Request $request): Response
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);

        return $kernel->handle($request);
    }
}
