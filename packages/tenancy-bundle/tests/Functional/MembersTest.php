<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional;

use Override;
use Phil\TenancyBundle\Infrastructure\Http\ConfiguredHostTenants;
use Phil\TenancyBundle\Infrastructure\Http\RedirectHostAlias;
use Phil\TenancyBundle\Infrastructure\Security\ScopedUserProvidersPass;
use Phil\TenancyBundle\Infrastructure\Security\TenantRequestMatcher;
use Phil\TenancyBundle\Infrastructure\Security\TenantUserProviders;
use Phil\TenancyBundle\Tests\Functional\Members\MembersKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * Members of each tenant in one application: each club's host, or its alias, enters the club before the firewall;
 * a club can sign its members in with its own firewall, and each club loads its accounts from its own provider.
 */
#[CoversClass(RedirectHostAlias::class)]
#[CoversClass(ConfiguredHostTenants::class)]
#[CoversClass(TenantRequestMatcher::class)]
#[CoversClass(TenantUserProviders::class)]
#[CoversClass(ScopedUserProvidersPass::class)]
final class MembersTest extends WebTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return MembersKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        FunctionalTestCase::skipWithoutEventDispatcher();
    }

    public function testAnAliasIsSentToItsHost(): void
    {
        $browser = self::createClient();

        $browser->request('GET', 'http://www.club-a.test/whoami?page=2');
        self::assertResponseRedirects('http://club-a.test/whoami?page=2', 301);

        $browser->request('POST', 'http://www.club-a.test/whoami');
        self::assertResponseRedirects('http://club-a.test/whoami', 308);
    }

    public function testEachClubSignsInItsOwnMembers(): void
    {
        $browser = self::createClient();

        self::assertSame(['account' => 'ana', 'firewall' => 'main', 'tenant' => 'a'], $this->json($browser, 'club-a.test', 'ana'));
        self::assertSame(['account' => 'ben', 'firewall' => 'club_b', 'tenant' => 'b'], $this->json($browser, 'club-b.test', 'ben'));

        $browser->request('GET', 'http://club-a.test/whoami', server: ['HTTP_X_LOGIN' => 'ben']);
        self::assertResponseStatusCodeSame(401);
        $browser->request('GET', 'http://club-b.test/whoami', server: ['HTTP_X_LOGIN' => 'ana']);
        self::assertResponseStatusCodeSame(401);
        $browser->request('GET', 'http://club-b.test/whoami', server: ['HTTP_X_LOGIN' => 'sam']);
        self::assertResponseStatusCodeSame(401);
    }

    /**
     * The session cookie of a club, copied to the host of another that the same firewall serves, signs no one in.
     */
    #[TestWith(['club-a.test', 'ana', 'club-c.test'])]
    #[TestWith(['club-c.test', 'cid', 'club-a.test'])]
    #[TestWith(['central.test', 'sam', 'club-c.test'])]
    #[TestWith(['club-a.test', 'ana', 'central.test'])]
    public function testTheSessionOfAClubIsNotSignedInOnAnother(string $home, string $member, string $other): void
    {
        $browser = self::createClient();
        $this->json($browser, $home, $member);
        $browser->request('GET', 'http://'.$home.'/whoami');
        self::assertStringContainsString('"account":"'.$member.'"', (string) $browser->getResponse()->getContent(), 'The session is signed in at home.');
        $session = $browser->getCookieJar()->get('MOCKSESSID', '/', $home);
        self::assertNotNull($session);
        $browser->getCookieJar()->set(new Cookie('MOCKSESSID', $session->getValue(), domain: $other));

        $browser->request('GET', 'http://'.$other.'/whoami');

        self::assertStringContainsString('"account":null', (string) $browser->getResponse()->getContent());
    }

    public function testARequestInNoClubSignsInTheStaff(): void
    {
        $browser = self::createClient();

        self::assertSame(['account' => 'sam', 'firewall' => 'main', 'tenant' => null], $this->json($browser, 'central.test', 'sam'));

        $browser->request('GET', 'http://central.test/whoami', server: ['HTTP_X_LOGIN' => 'ana']);
        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(KernelBrowser $browser, string $host, string $login): array
    {
        $browser->request('GET', 'http://'.$host.'/whoami', server: ['HTTP_X_LOGIN' => $login]);
        self::assertResponseIsSuccessful();
        $decoded = json_decode((string) $browser->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
