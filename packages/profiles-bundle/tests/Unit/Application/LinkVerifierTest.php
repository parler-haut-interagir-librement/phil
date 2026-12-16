<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Application;

use Phil\ProfilesBundle\Application\LinkVerifier;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Event\ProfileUpdated;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Exception\ProfileNotFound;
use Phil\ProfilesBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ProfilesBundle\Tests\Unit\Fixture\FakeChecker;
use Phil\ProfilesBundle\Tests\Unit\Fixture\RecordingRepository;
use Phil\ProfilesBundle\Tests\Unit\Fixture\World;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkVerifier::class)]
final class LinkVerifierTest extends TestCase
{
    use AssertsThrown;

    private const string BACK = '<a rel="me" href="https://site.example/members/ana">Me</a>';

    private World $world;

    private Url $profile;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->world->profiles->create('ana', 'Ana');
        $this->world->profiles->changeLinks('ana', ['https://blog.example/', 'https://social.example/@ana', 'https://down.example/'], Audience::Public);
        $this->world->events->clear();

        $this->profile = Url::fromString('https://site.example/members/ana');
    }

    public function testTheLinksThatLinkBack(): void
    {
        $fetcher = new FakeChecker([
            'https://blog.example/' => self::BACK,
            'https://social.example/@ana' => '<a href="https://site.example/members/ana">no rel</a>',
        ]);
        $verifier = new LinkVerifier($this->world->repository, $fetcher, $this->world->clock, $this->world->events);

        self::assertSame(['https://blog.example/'], $verifier->verify('ana', $this->profile));
        self::assertSame(['https://blog.example/', 'https://social.example/@ana', 'https://down.example/'], $fetcher->fetched);
        $links = $this->world->repository->find('ana')?->links() ?? [];
        self::assertEquals($this->world->clock->now()->setTime(10, 0), $links[0]['verified_at']);
        self::assertNull($links[1]['verified_at']);
        self::assertNull($links[2]['verified_at']);
        self::assertEquals([new ProfileUpdated('ana')], $this->world->events->all());
    }

    public function testALinkThatNoLongerLinksBackLosesItsMark(): void
    {
        $this->world->repository->find('ana')?->markVerified(['https://social.example/@ana'], $this->world->clock->now());
        $verifier = new LinkVerifier($this->world->repository, new FakeChecker([]), $this->world->clock);

        self::assertSame([], $verifier->verify('ana', $this->profile));
        self::assertSame([null, null, null], array_column($this->world->repository->find('ana')?->links() ?? [], 'verified_at'));
    }

    public function testALinkRemovedDuringTheFetchesStaysRemoved(): void
    {
        $profiles = $this->world->profiles;
        $fetcher = new FakeChecker(
            ['https://blog.example/' => self::BACK, 'https://social.example/@ana' => self::BACK],
            static function (Url $url) use ($profiles): void {
                if ('https://down.example/' === $url->toString()) {
                    $profiles->changeLinks('ana', ['https://social.example/@ana'], Audience::Public);
                }
            },
        );
        $verifier = new LinkVerifier($this->world->repository, $fetcher, $this->world->clock);

        self::assertSame(['https://social.example/@ana'], $verifier->verify('ana', $this->profile));
        $links = $this->world->repository->find('ana')?->links() ?? [];
        self::assertSame(['https://social.example/@ana'], array_column($links, 'url'));
        self::assertNotNull($links[0]['verified_at']);
    }

    public function testAProfileErasedDuringTheFetches(): void
    {
        $profiles = $this->world->profiles;
        $fetcher = new FakeChecker(['https://blog.example/' => self::BACK], static fn () => $profiles->erase('ana'));
        $verifier = new LinkVerifier($this->world->repository, $fetcher, $this->world->clock, $this->world->events);
        $this->world->events->clear();

        self::assertSame([], $verifier->verify('ana', $this->profile));
        self::assertNull($this->world->repository->find('ana'));
        self::assertCount(1, $this->world->events->all());
    }

    public function testTheVerificationIsWrittenToTheStore(): void
    {
        $repository = new RecordingRepository($this->world->repository);
        $verifier = new LinkVerifier($repository, new FakeChecker(['https://blog.example/' => self::BACK]), $this->world->clock);

        $verifier->verify('ana', $this->profile);

        self::assertSame(1, $repository->writes('markVerified'));
        self::assertSame(0, $repository->writes('save'));
    }

    public function testNoProfile(): void
    {
        $verifier = new LinkVerifier($this->world->repository, new FakeChecker([]), $this->world->clock);

        self::assertThrown(ProfileNotFound::class, '"ghost"', fn (): array => $verifier->verify('ghost', $this->profile));
        self::assertThrown(InvalidProfile::class, 'A member', fn (): array => $verifier->verify('', $this->profile));
    }
}
