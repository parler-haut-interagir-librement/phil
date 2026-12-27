<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use Phil\ActivitypubBundle\Application\Publisher;
use Phil\ActivitypubBundle\Domain\NoteType;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;
use Phil\ActivitypubBundle\Infrastructure\Http\ActivityResponse;
use Phil\ActivitypubBundle\Infrastructure\Http\FollowersController;
use Phil\ActivitypubBundle\Infrastructure\Http\ObjectController;
use Phil\ActivitypubBundle\Infrastructure\Http\OutboxController;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\ActivitypubBundle\Tests\Fixtures\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(ActivityResponse::class)]
#[CoversClass(FollowersController::class)]
#[CoversClass(ObjectController::class)]
#[CoversClass(OutboxController::class)]
#[CoversClass(Publisher::class)]
final class CollectionsTest extends TestCase
{
    private const string OUTBOX = Federation::LOCAL.'/outbox';

    private const string CONTEXT = 'https://www.w3.org/ns/activitystreams';

    private Site $site;

    protected function setUp(): void
    {
        $this->site = new Site();
    }

    public function testAnEmptyOutboxHasOneEmptyPage(): void
    {
        $response = $this->outbox();

        self::assertSame('application/activity+json', $response->headers->get('Content-Type'));
        self::assertStringContainsString('"'.self::OUTBOX.'"', (string) $response->getContent());
        self::assertSame([
            '@context' => self::CONTEXT, 'id' => self::OUTBOX, 'type' => 'OrderedCollection', 'totalItems' => 0,
            'first' => self::OUTBOX.'?page=1', 'last' => self::OUTBOX.'?page=1',
        ], $this->json($response));
        self::assertSame([
            '@context' => self::CONTEXT, 'id' => self::OUTBOX.'?page=1', 'type' => 'OrderedCollectionPage', 'partOf' => self::OUTBOX, 'totalItems' => 0, 'orderedItems' => [],
        ], $this->json($this->outbox('?page=1')));
    }

    public function testTheOutboxIsReadByPages(): void
    {
        for ($i = 0; $i < 41; ++$i) {
            $this->publish(\sprintf('n%02d', $i), Activity::PUBLIC);
        }

        $this->publish('private', Federation::REMOTE);

        self::assertSame([41, self::OUTBOX.'?page=3'], [$this->json($this->outbox())['totalItems'] ?? null, $this->json($this->outbox())['last'] ?? null]);

        $pages = array_map(fn (int $page): array => $this->json($this->outbox('?page='.$page)), [1, 2, 3]);
        self::assertSame([20, 20, 1], array_map(static fn (array $page): int => \is_array($page['orderedItems'] ?? null) ? \count($page['orderedItems']) : -1, $pages));
        self::assertSame([null, self::OUTBOX.'?page=1', self::OUTBOX.'?page=2'], array_map(static fn (array $page): mixed => $page['prev'] ?? null, $pages));
        self::assertSame([self::OUTBOX.'?page=2', self::OUTBOX.'?page=3', null], array_map(static fn (array $page): mixed => $page['next'] ?? null, $pages));

        self::assertIsArray($pages[2]['orderedItems'] ?? null);
        self::assertSame([[
            'id' => Federation::LOCAL.'/objects/n00#create',
            'type' => 'Create',
            'actor' => Federation::LOCAL,
            'object' => $this->note('n00', Activity::PUBLIC)->toJsonLd(),
            'to' => [Activity::PUBLIC],
        ]], $pages[2]['orderedItems']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badPages(): iterable
    {
        yield 'zero' => ['?page=0'];
        yield 'negative' => ['?page=-1'];
        yield 'a word' => ['?page=abc'];
        yield 'nothing' => ['?page='];
        yield 'a list' => ['?page[]=1'];
        yield 'after the last' => ['?page=2'];
    }

    #[DataProvider('badPages')]
    public function testAPageThatDoesNotExistIsNotFound(string $query): void
    {
        self::assertSame(404, $this->outbox($query)->getStatusCode());
    }

    public function testATextIsServed(): void
    {
        $this->publish('one', Activity::PUBLIC);
        $response = $this->object('one');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['@context' => self::CONTEXT, ...$this->note('one', Activity::PUBLIC)->toJsonLd()], $this->json($response));
    }

    public function testADeletedTextIsGone(): void
    {
        $this->publish('one', Activity::PUBLIC);
        $this->site->publisher->delete(Site::actor(), Address::of(Federation::LOCAL.'/objects/one'));
        $response = $this->object('one');

        self::assertSame(410, $response->getStatusCode());
        self::assertSame(['@context' => self::CONTEXT, 'id' => Federation::LOCAL.'/objects/one', 'type' => 'Tombstone'], $this->json($response));
    }

    public function testAPrivateTextIsNotShownEvenDeleted(): void
    {
        $this->publish('secret', Federation::REMOTE);
        self::assertSame(404, $this->object('secret')->getStatusCode());

        $this->site->publisher->delete(Site::actor(), Address::of(Federation::LOCAL.'/objects/secret'));
        self::assertSame(404, $this->object('secret')->getStatusCode());
    }

    public function testTheFollowersAreCountedNeverNamed(): void
    {
        $this->site->followedBy(Federation::REMOTE, 'https://other.example/users/eve');

        self::assertSame(
            ['@context' => self::CONTEXT, 'id' => Federation::LOCAL.'/followers', 'type' => 'OrderedCollection', 'totalItems' => 2],
            $this->json(new FollowersController(new Actors(Site::actor()), $this->site->stores->followers)('alice')),
        );
    }

    public function testAnUnknownActorHasNothing(): void
    {
        $actors = new Actors();

        self::assertSame(404, new FollowersController($actors, $this->site->stores->followers)('alice')->getStatusCode());
        self::assertSame(404, new OutboxController($actors, $this->site->stores->objects)(new Request(), 'alice')->getStatusCode());
        self::assertSame(404, new ObjectController($actors, $this->site->stores->objects)('alice', 'one')->getStatusCode());
        self::assertSame(404, $this->object('unknown')->getStatusCode());
    }

    private function publish(string $key, string $to): void
    {
        $this->site->publisher->create(Site::actor(), $this->note($key, $to));
        $this->site->clock->modify('+1 second');
    }

    private function note(string $key, string $to): Note
    {
        return new Note(Address::of(Federation::LOCAL.'/objects/'.$key), Address::of(Federation::LOCAL), NoteType::Note, 'é', Federation::at(), to: [$to]);
    }

    private function outbox(string $query = ''): Response
    {
        return new OutboxController(new Actors(Site::actor()), $this->site->stores->objects)(Request::create('/actors/alice/outbox'.$query), 'alice');
    }

    private function object(string $key): Response
    {
        return new ObjectController(new Actors(Site::actor()), $this->site->stores->objects)('alice', $key);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(Response $response): array
    {
        $document = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($document);

        return $document;
    }
}
