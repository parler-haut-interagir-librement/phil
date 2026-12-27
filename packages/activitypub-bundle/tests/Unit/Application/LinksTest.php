<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\ActorFinder;
use Phil\ActivitypubBundle\Application\Contract\RemoteWebFinger;
use Phil\ActivitypubBundle\Application\InstancePolicy;
use Phil\ActivitypubBundle\Application\ShareLink;
use Phil\ActivitypubBundle\Domain\Exception\InstanceRefused;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Remotes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ActorFinder::class)]
#[CoversClass(InstancePolicy::class)]
#[CoversClass(ShareLink::class)]
final class LinksTest extends TestCase
{
    private const string PAGE = 'https://example.com/articles/1?a=b&c';

    private const string TEXT = '?text=Title%0Ahttps%3A%2F%2Fexample.com%2Farticles%2F1%3Fa%3Db%26c';

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function servers(): iterable
    {
        yield 'a host' => ['mastodon.social', 'https://mastodon.social/share'];
        yield 'spaces around' => [" mastodon.social\n", 'https://mastodon.social/share'];
        yield 'an address' => ['https://mastodon.social/@me', 'https://mastodon.social/share'];
        yield 'an address without its scheme' => ['mastodon.social/@me', 'https://mastodon.social/share'];
        yield 'an address without account' => ['mastodon.social/about', 'https://mastodon.social/share'];
        yield 'a handle' => ['@me@mastodon.social', 'https://mastodon.social/share'];
        yield 'a port' => ['social.example:8443', 'https://social.example:8443/share'];
        yield 'accents' => ['exämple.org', 'https://xn--exmple-cua.org/share'];
        yield 'an account in the address' => ['https://user@social.example/', 'https://social.example/share'];
        yield 'nothing' => ['', null];
        yield 'one word' => ['localhost', null];
        yield 'a script' => ['javascript:alert(1)', null];
        yield 'plain http' => ['http://mastodon.social', null];
        yield 'words' => ['my server.example', null];
        yield 'a handle without host' => ['@me@', null];
    }

    #[DataProvider('servers')]
    public function testTheServerOfTheReader(string $typed, ?string $share): void
    {
        self::assertSame(null === $share ? null : $share.self::TEXT, new ShareLink(['example.com'])->to($typed, Address::of(self::PAGE), ' Title '));
    }

    public function testATitleIsCutAndMayBeAbsent(): void
    {
        $page = Address::of('https://example.com/');
        $links = new ShareLink(['example.com']);

        self::assertSame('https://a.example/share?text='.rawurlencode(str_repeat('é', 300)."\nhttps://example.com/"), $links->to('a.example', $page, str_repeat('é', 301)));
        self::assertSame('https://a.example/share?text='.rawurlencode('https://example.com/'), $links->to('a.example', $page, ''));
    }

    public function testOnlyAPageOfTheSiteIsShared(): void
    {
        $links = new ShareLink(['Example.com', 'www.example.com']);

        self::assertSame(self::PAGE, $links->page(self::PAGE)?->value);
        self::assertSame('https://www.example.com/', $links->page('https://WWW.example.com')?->value);
        self::assertNull($links->page('https://other.example/'));
        self::assertNull($links->page('/articles/1'));
    }

    public function testAnActorIsFoundByItsHandle(): void
    {
        $remotes = new Remotes(Federation::remote());

        self::assertSame(Federation::REMOTE, $this->finder($remotes)->find(' @bob@handles.example ')->id->value);
        self::assertSame([Federation::REMOTE], $remotes->fetched);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function blocked(): iterable
    {
        yield 'the server of the handle' => ['handles.example', 'handles.example'];
        yield 'the server of the actor' => ['remote.example', 'remote.example'];
    }

    #[DataProvider('blocked')]
    public function testABlockedServerIsNotAsked(string $blocked, string $named): void
    {
        $remotes = new Remotes(Federation::remote());

        try {
            $this->finder($remotes, new InstancePolicy([$blocked]))->find('@bob@handles.example');
            self::fail('A blocked server was asked.');
        } catch (InstanceRefused $instanceRefused) {
            self::assertSame(InstanceRefused::host($named)->getMessage(), $instanceRefused->getMessage());
        }

        self::assertSame([], $remotes->fetched);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function hosts(): iterable
    {
        yield 'the server' => ['spam.example', false];
        yield 'the dot of the root' => ['spam.example.', false];
        yield 'the dot and a port' => ['Spam.Example.:8443', false];
        yield 'a subdomain' => ['a.spam.example', false];
        yield 'another that ends alike' => ['notspam.example', true];
    }

    #[DataProvider('hosts')]
    public function testABlockCannotBeGoneAround(string $host, bool $allowed): void
    {
        self::assertSame($allowed, new InstancePolicy(['Spam.example'])->allows($host));
        self::assertSame(!$allowed, new InstancePolicy([], ['Spam.example'])->allows($host));
    }

    private function finder(Remotes $remotes, InstancePolicy $policy = new InstancePolicy()): ActorFinder
    {
        $webFinger = self::createStub(RemoteWebFinger::class);
        $webFinger->method('resolve')->willReturn(Address::of(Federation::REMOTE));

        return new ActorFinder($webFinger, $remotes, $policy);
    }
}
