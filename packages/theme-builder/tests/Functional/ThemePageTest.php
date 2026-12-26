<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Functional;

use Override;
use Phil\ThemeBuilder\Format\DtcgFormat;
use Phil\ThemeBuilder\Format\ShadcnFormat;
use Phil\ThemeBuilder\Tests\Functional\App\TestKernel;
use Phil\ThemeBuilder\ThemeBuilder;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page in an application that imports the files of the package.
 */
#[CoversNothing]
final class ThemePageTest extends TestCase
{
    private const array ADDRESSES = ['/admin/theme/', '/admin/theme/result', '/admin/theme/preview.css', '/admin/theme/file/css', '/admin/theme/file/dtcg', '/admin/theme/file/shadcn'];

    private ?TestKernel $kernel = null;

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    public function testEveryAddressIsForAnAdministrator(): void
    {
        foreach (self::ADDRESSES as $address) {
            self::assertSame(401, $this->get($address)->getStatusCode(), $address);
            self::assertSame(403, $this->get($address, 'member')->getStatusCode(), $address);
            self::assertSame(200, $this->get($address, 'admin')->getStatusCode(), $address);
        }
    }

    public function testWithoutSecurityThePageRefusesEveryone(): void
    {
        foreach (self::ADDRESSES as $address) {
            self::assertSame(403, $this->get($address, environment: 'unguarded')->getStatusCode(), $address);
        }
    }

    public function testAnApplicationThatGuardsThePageItselfAsksNothing(): void
    {
        self::assertSame(200, $this->get('/admin/theme/', environment: 'open')->getStatusCode());
    }

    public function testTheApplicationShowsItsOwnRecipes(): void
    {
        $page = (string) $this->get('/admin/theme/', environment: 'open')->getContent();

        self::assertStringContainsString('The recipes of the site, dark', $page);
        self::assertStringNotContainsString('Main button', $page);
        self::assertStringContainsString('Main button', (string) $this->get('/admin/theme/', 'admin')->getContent());
    }

    public function testThePageSpeaksTheLanguageOfThePerson(): void
    {
        $page = (string) $this->get('/admin/theme/', 'admin', language: 'fr')->getContent();

        self::assertStringContainsString('<html lang="fr">', $page);
        self::assertStringContainsString('Couleurs du thème', $page);
        self::assertMatchesRegularExpression('/\d,\d\d:1/', $page);
    }

    public function testWhatIsNoChoiceIsRefused(): void
    {
        self::assertSame(400, $this->get('/admin/theme/?brand[]=%23fff', 'admin')->getStatusCode());
        self::assertSame(404, $this->get('/admin/theme/file/exe', 'admin')->getStatusCode());
        self::assertSame(200, $this->get('/admin/theme/?brand=%ff', 'admin')->getStatusCode());
        self::assertSame(422, $this->get('/admin/theme/file/css?brand=%ff', 'admin')->getStatusCode());
    }

    public function testTheServicesAreThereToInject(): void
    {
        $this->get('/admin/theme/', 'admin');
        $container = $this->kernel?->getContainer();

        foreach ([ThemeBuilder::class, DtcgFormat::class, ShadcnFormat::class] as $service) {
            self::assertInstanceOf($service, $container?->get('test.'.$service));
        }
    }

    private function get(string $address, ?string $person = null, string $environment = 'test', string $language = 'en'): Response
    {
        $this->kernel?->shutdown();
        $this->kernel = new TestKernel($environment, true);
        $request = Request::create($address, server: ['HTTP_ACCEPT_LANGUAGE' => $language, ...(null === $person ? [] : ['PHP_AUTH_USER' => $person, 'PHP_AUTH_PW' => 'x'])]);

        return $this->kernel->handle($request);
    }
}
