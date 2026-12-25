<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Tests\Functional;

use DateTimeImmutable;
use Override;
use Phil\SamlSpBundle\Infrastructure\Routing\RoutedEndpoints;
use Phil\SamlSpBundle\Infrastructure\Security\SamlAuthenticator;
use Phil\SamlSpBundle\Tests\Fixtures\Saml;
use Phil\SamlSpBundle\Tests\Fixtures\TemporaryDirectory;
use Phil\SamlSpBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * The attack of an application registered at the same identity provider, which signs for both with one key: it obtains
 * an assertion made for itself, and posts it here with its own name in `Host`.
 */
#[CoversClass(RoutedEndpoints::class)]
final class PublicOriginTest extends WebTestCase
{
    private static string $directory = '';

    #[Override]
    protected function setUp(): void
    {
        self::$directory = sys_get_temp_dir().'/phil-saml-sp-bundle-origin-'.bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        TemporaryDirectory::remove(self::$directory);
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): TestKernel
    {
        return new TestKernel('test', true, self::$directory, ['public_origin' => 'https://app.example.com']);
    }

    public function testTheAssertionOfAnotherServiceIsRefusedUnderItsHost(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $client->setServerParameters(['HTTPS' => 'on', 'HTTP_HOST' => 'app.example.com']);
        $client->request('GET', '/saml/acme/login');

        $id = (string) Saml::query((string) $client->getResponse()->headers->get('Location'), 'RelayState');
        $token = $client->getCookieJar()->get(SamlAuthenticator::COOKIE)?->getValue();
        self::assertIsString($token);

        $client->setServerParameter('HTTP_HOST', 'evil.example');
        $client->getCookieJar()->set(new Cookie(SamlAuthenticator::COOKIE, $token, null, '/', 'evil.example'));
        $client->request('POST', '/saml/acme/acs', ['SAMLResponse' => Saml::response($id, new DateTimeImmutable(), base: 'https://evil.example/saml/acme'), 'RelayState' => $id]);
        self::assertResponseStatusCodeSame(403);

        $client->request('GET', '/saml/acme/metadata');
        $metadata = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('entityID="https://app.example.com/saml/acme/metadata"', $metadata);
        self::assertStringNotContainsString('evil.example', $metadata);
    }
}
