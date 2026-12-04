<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\Http;

use DateTimeImmutable;
use Phil\PrivacyBundle\Domain\Consent\ConsentCategory;
use Phil\PrivacyBundle\Domain\Consent\ConsentChoice;
use Phil\PrivacyBundle\Domain\Consent\ConsentPolicy;
use Phil\PrivacyBundle\Domain\Cookie\CookieInventory;
use Phil\PrivacyBundle\Domain\Cookie\DeclaredCookie;
use Phil\PrivacyBundle\Infrastructure\Http\WithdrawnCookies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(WithdrawnCookies::class)]
final class WithdrawnCookiesTest extends TestCase
{
    public function testAWithdrawnCategoryExpiresEveryVariantOfItsCookies(): void
    {
        $response = $this->expire(['analytics', 'videos'], ['videos']);

        self::assertSame([
            '_visit / - secure=0 httpOnly=0',
            '_visit / example.com secure=0 httpOnly=0',
            '_visit /shop - secure=0 httpOnly=0',
            '_visit /shop example.com secure=0 httpOnly=0',
        ], $this->cleared($response));
    }

    public function testAFamilyIsExpiredByTheNamesTheBrowserSent(): void
    {
        $response = $this->expire(['analytics', 'videos'], ['videos'], ['_pk_id.1.ab' => 'x', '_pk_id.2.cd' => 'y', 'other' => 'z', 'PHPSESSID' => 's']);

        self::assertSame(['_pk_id.1.ab / - secure=0 httpOnly=0', '_pk_id.2.cd / - secure=0 httpOnly=0'], \array_slice($this->cleared($response), 0, 2));
        self::assertCount(6, $this->cleared($response));
    }

    public function testACookieOfARefusedCategoryTheBrowserSentIsExpiredWithoutAWithdrawal(): void
    {
        $response = $this->expire([], [], ['_visit' => 'x', 'PHPSESSID' => 's', 'phil_privacy_consent' => 'c', '123' => 'n']);

        self::assertCount(4, $this->cleared($response));
        self::assertSame([], $this->cleared($this->expire([], [])));
    }

    public function testACookieOfANumericNameIsExpiredByItsName(): void
    {
        $policy = new ConsentPolicy('1', [new ConsentCategory('analytics', false, ['en' => 'Measurement'])]);
        $withdrawn = new WithdrawnCookies(CookieInventory::fromArray([
            'analytics' => ['1*' => ['purpose' => 'x', 'duration' => 'P1D']],
        ], $policy), $policy);
        $response = new Response();

        // PHP turns the name `123` into an integer key of the cookies the browser sent.
        $withdrawn->expire(new Request(cookies: ['123' => 'n', 'other' => 'o']), $response, [], $this->choice([]));

        self::assertSame(['123 / - secure=0 httpOnly=0'], $this->cleared($response));
    }

    public function testNothingGrantedIsExpired(): void
    {
        self::assertSame([], $this->cleared($this->expire(['analytics', 'videos'], ['analytics', 'videos'], ['_visit' => 'x', '_pk_id.1' => 'y'])));
    }

    public function testASecureRequestOrAPrefixedNameExpiresSecurely(): void
    {
        $secure = $this->expire(['videos'], [], [], true);
        self::assertSame(['__Host-v / - secure=1 httpOnly=0', '__Secure-v / - secure=1 httpOnly=0'], $this->cleared($secure));

        $plain = $this->expire(['videos'], [], ['__Host-v' => 'x']);
        self::assertSame(['__Host-v / - secure=1 httpOnly=0', '__Secure-v / - secure=1 httpOnly=0'], $this->cleared($plain));
    }

    public function testTheStorageOfTheRefusedCategoriesIsGivenToTheBrowser(): void
    {
        $withdrawn = $this->withdrawn();

        self::assertSame([['name' => 'player', 'storage' => 'local_storage'], ['name' => 'tab*', 'storage' => 'session_storage']], $withdrawn->storage($this->choice([])));
        self::assertSame([], $withdrawn->storage($this->choice(['analytics', 'videos'])));
    }

    /**
     * @param list<string>              $before
     * @param list<string>              $granted
     * @param array<int|string, string> $cookies
     */
    private function expire(array $before, array $granted, array $cookies = [], bool $secure = false): Response
    {
        $request = new Request(cookies: $cookies, server: $secure ? ['HTTPS' => 'on'] : []);
        $response = new Response();
        $this->withdrawn()->expire($request, $response, $before, $this->choice($granted));

        return $response;
    }

    private function withdrawn(): WithdrawnCookies
    {
        $policy = new ConsentPolicy('1', [
            new ConsentCategory('session', true, ['en' => 'Session']),
            new ConsentCategory('analytics', false, ['en' => 'Measurement']),
            new ConsentCategory('videos', false, ['en' => 'Videos']),
        ]);

        return new WithdrawnCookies(CookieInventory::fromArray([
            'session' => ['PHPSESSID' => ['purpose' => 'x', 'duration' => 'session', 'path' => ['/', '/shop']]],
            'analytics' => [
                '_visit' => ['purpose' => 'x', 'duration' => 'P1D', 'path' => '/shop', 'domain' => '.example.com'],
                '_pk_id.*' => ['purpose' => 'x', 'duration' => 'P1D'],
                'player' => ['purpose' => 'x', 'duration' => 'P1D', 'storage' => 'local_storage'],
                'tab*' => ['purpose' => 'x', 'duration' => 'P1D', 'storage' => 'session_storage'],
            ],
            'videos' => [
                '__Host-v' => ['purpose' => 'x', 'duration' => 'P1D'],
                '__Secure-v' => ['purpose' => 'x', 'duration' => 'P1D'],
            ],
        ], $policy)->with(new DeclaredCookie('phil_privacy_consent', null, ['en' => 'x'], 'P6M')), $policy);
    }

    /**
     * @param list<string> $granted
     */
    private function choice(array $granted): ConsentChoice
    {
        return new ConsentChoice(str_repeat('a', 32), '1', $granted, new DateTimeImmutable('2026-12-04'));
    }

    /**
     * @return list<string>
     */
    private function cleared(Response $response): array
    {
        $cleared = array_map(
            static fn (Cookie $cookie): string => \sprintf('%s %s %s secure=%d httpOnly=%d', $cookie->getName(), $cookie->getPath(), $cookie->getDomain() ?? '-', (int) $cookie->isSecure(), (int) $cookie->isHttpOnly()),
            array_filter($response->headers->getCookies(), static fn (Cookie $cookie): bool => $cookie->isCleared()),
        );
        self::assertCount(\count($response->headers->getCookies()), $cleared);
        sort($cleared);

        return $cleared;
    }
}
