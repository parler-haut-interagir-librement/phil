<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Functional;

use DateTimeImmutable;
use Phil\ActivitypubBundle\Application\ActorFinder;
use Phil\ActivitypubBundle\Application\Departure;
use Phil\ActivitypubBundle\Application\Follows;
use Phil\ActivitypubBundle\Application\Keys\KeyRotation;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Publisher;
use Phil\ActivitypubBundle\Application\Votes;
use Phil\ActivitypubBundle\Domain\Contract\FollowerStore;
use Phil\ActivitypubBundle\Domain\Contract\SignatureVersionStore;
use Phil\ActivitypubBundle\Domain\NoteType;
use Phil\ActivitypubBundle\Domain\SignatureVersion;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;
use Phil\ActivitypubBundle\Tests\Functional\App\Network;
use Phil\ActivitypubBundle\Tests\Functional\App\ReceivedReplies;
use Phil\ActivitypubBundle\Tests\Functional\App\SiteActors;
use Phil\ActivitypubBundle\Tests\Functional\App\SiteKernel;
use Phil\Publishing\PagePublished;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Environment;

/**
 * Two applications on http://localhost, whole, that follow, reply and leave as two servers of the Fediverse do.
 */
#[CoversNothing]
final class TwoSitesTest extends TestCase
{
    private SiteKernel $here;

    private SiteKernel $there;

    protected function setUp(): void
    {
        $this->here = new SiteKernel('site8001', true);
        $this->there = new SiteKernel('site8002', true);
        Network::open($this->here, $this->there);
        $this->here->start();
        $this->there->start();
    }

    protected function tearDown(): void
    {
        $this->here->shutdown();
        $this->there->shutdown();
        Network::open();

        // The kernel in debug installs a handler of exceptions, which PHPUnit wants gone.
        restore_exception_handler();
    }

    public function testAFollowIsAcceptedAndAnnouncementsArrive(): void
    {
        $alice = $this->alice($this->here);
        $club = $this->here->service(ActorFinder::class)->find('@club@localhost:8002');
        self::assertSame('http://localhost:8002/actors/club', $club->id->value);

        $this->here->service(Follows::class)->follow($alice, $club);

        self::assertTrue($this->here->service(Follows::class)->of($alice)[0]->accepted);
        self::assertTrue($this->there->service(FollowerStore::class)->has($club->id, $alice->actor->id));
        self::assertSame(SignatureVersion::Rfc9421, $this->here->service(SignatureVersionStore::class)->find('localhost:8002'));
        self::assertContains('POST :8002/actors/club/inbox 202', Network::exchanges());
        self::assertContains('POST :8001/actors/alice/inbox 202', Network::exchanges());

        $this->here->service(Follows::class)->unfollow($alice, $club->id);
        self::assertFalse($this->there->service(FollowerStore::class)->has($club->id, $alice->actor->id));
    }

    public function testAReplyReachesTheModerationOfThePage(): void
    {
        $alice = $this->alice($this->here);
        $publisher = $this->here->service(Publisher::class);
        $page = Address::of('http://localhost:8002/articles/1');
        $note = new Note($publisher->address($alice, 'reply'), $alice->actor->id, NoteType::Note, '<p>Hello</p>', new DateTimeImmutable(), inReplyTo: $page);
        $publisher->create($alice, $note, [$this->here->service(ActorFinder::class)->find('@alice@localhost:8002')]);

        $replies = $this->there->service(ReceivedReplies::class)->replies;
        self::assertCount(1, $replies);
        self::assertSame(['http://localhost:8002/articles/1', '<p>Hello</p>', $alice->actor->id->value], [$replies[0]->inReplyTo->value, $replies[0]->reply->content, $replies[0]->author->id->value]);

        self::assertSame(200, $this->get($this->here, '/actors/alice/objects/reply')->getStatusCode());
        $publisher->delete($alice, $note->id);
        self::assertSame(410, $this->get($this->here, '/actors/alice/objects/reply')->getStatusCode());
    }

    public function testAPageOnlineShowsInTheOutbox(): void
    {
        $dispatcher = $this->here->getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new PagePublished(Url::fromString('https://example.com/articles/1'), 'en', true, 'article-1'));

        $outbox = json_decode((string) $this->get($this->here, '/actors/alice/outbox')->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($outbox);
        self::assertSame([1, 'http://localhost:8001/actors/alice/outbox?page=1'], [$outbox['totalItems'] ?? null, $outbox['first'] ?? null]);
        self::assertStringContainsString('https://example.com/articles/1', (string) $this->get($this->here, '/actors/alice/outbox?page=1')->getContent());

        foreach (['page=0', 'page=abc', 'page[]=1', 'page=2'] as $query) {
            self::assertSame(404, $this->get($this->here, '/actors/alice/outbox?'.$query)->getStatusCode(), $query);
        }
    }

    public function testANewKeyIsTrustedAtOnceAndAnErasedActorIsForgotten(): void
    {
        $alice = $this->alice($this->here);
        $club = $this->here->service(ActorFinder::class)->find('@club@localhost:8002');
        $this->here->service(Follows::class)->follow($alice, $club);

        self::assertSame(2, $this->here->service(KeyRotation::class)->rotate('alice')->number);
        self::assertTrue($this->here->service(Votes::class)->like($this->alice($this->here), Address::of('http://localhost:8002/actors/club/objects/1'), $club));

        self::assertGreaterThan(0, $this->here->service(Departure::class)->announce($this->alice($this->here)));
        self::assertSame(0, $this->there->service(FollowerStore::class)->countOf($club->id));

        $refused = array_filter(Network::exchanges(), static fn (string $exchange): bool => !str_ends_with($exchange, ' 200') && !str_ends_with($exchange, ' 202'));
        self::assertSame([], $refused);
    }

    public function testTheRoutesAnswerOnlyWhatTheyShould(): void
    {
        self::assertSame(200, $this->get($this->here, '/.well-known/webfinger?resource=acct:alice@localhost:8001')->getStatusCode());
        self::assertSame(200, $this->get($this->here, '/actors/alice/followers')->getStatusCode());
        self::assertSame(404, $this->get($this->here, '/actors/nobody')->getStatusCode());
        self::assertSame(404, $this->get($this->here, '/actors/alice/objects/'.str_repeat('a', 65))->getStatusCode());
        self::assertSame(405, $this->get($this->here, '/actors/alice/inbox')->getStatusCode());
        self::assertSame(401, $this->here->handle(Request::create('http://localhost:8001/inbox', 'POST', content: '{"id":"https://a.example/1","type":"Like","actor":"https://a.example/b","object":"https://a.example/c"}'))->getStatusCode());
        self::assertSame(400, $this->here->handle(Request::create('http://localhost:8001/inbox', 'POST', content: '{'))->getStatusCode());
    }

    public function testTheSharePageSpeaksTheLanguageOfTheReader(): void
    {
        $path = '/share-to-fediverse?title=Caf%C3%A9%20%3Cb%3E&url='.rawurlencode('http://localhost:8001/articles/1');
        $form = (string) $this->get($this->here, '/fr'.$path)->getContent();

        self::assertStringContainsString('<html lang="fr">', $form);
        self::assertStringContainsString('<title>Partager sur le Fédivers</title>', $form);
        self::assertStringContainsString('Café &lt;b&gt;', $form);
        self::assertStringNotContainsString('aria-invalid', $form);
        self::assertStringContainsString('<label data-slot="field-label" for="phil-activitypub-server">Votre serveur</label>', $form);
        self::assertMatchesRegularExpression('{<input data-slot="input" id="phil-activitypub-server" aria-describedby="phil-activitypub-server-description"[^>]* name="server"[^>]* maxlength="255" required}', $form);
        self::assertStringContainsString('<p data-slot="field-description" id="phil-activitypub-server-description">', $form);
        self::assertStringContainsString('<button data-slot="button" type="submit">Préparer le lien</button>', $form);
        self::assertStringContainsString('href="/phil-ux/phil-ux.css"', $form);
        // AssetMapper, when the application has it, serves the public files of the bundles under a versioned name.
        self::assertMatchesRegularExpression('{<link rel="stylesheet" href="(/assets)?/bundles/philactivitypub/share(-[\w-]+)?\.css">}', $form);
        self::assertFileExists(\dirname(__DIR__, 2).'/public/share.css');
        self::assertDoesNotMatchRegularExpression('{<style|\sstyle=}i', $form, 'a strict content security policy refuses an inline style');
        self::assertStringContainsString('href="#main"', $form);
        self::assertStringContainsString('data-turbo="false"', $form);

        $ready = $this->here->handle(Request::create('http://localhost:8001/en'.$path, 'POST', ['server' => 'mastodon.social']));
        self::assertSame(200, $ready->getStatusCode());
        self::assertStringContainsString('https://mastodon.social/share?text=', (string) $ready->getContent());
        self::assertStringContainsString('role="status"', (string) $ready->getContent());

        $refused = $this->here->handle(Request::create('http://localhost:8001/en'.$path, 'POST', ['server' => 'javascript:alert(1)']));
        self::assertSame(422, $refused->getStatusCode());
        self::assertStringContainsString('<title>Error: Share on the Fediverse</title>', (string) $refused->getContent());
        self::assertStringContainsString('aria-describedby="phil-activitypub-server-description phil-activitypub-server-error" aria-invalid="true"', (string) $refused->getContent());
        self::assertStringContainsString('role="alert"', (string) $refused->getContent());
    }

    public function testTheShareButtonLeadsToTheSharePage(): void
    {
        $container = $this->here->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $twig = $container->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $button = trim($twig->render('@PhilActivitypub/share_button.html.twig', ['url' => 'http://localhost:8001/articles/1', 'title' => 'Café']));

        self::assertMatchesRegularExpression('{^<a data-slot="button" class="isButton isOutline" href="/en/share-to-fediverse\?[^"]*articles/1&amp;title=Caf%C3%A9" rel="nofollow">Share on the Fediverse</a>$}', $button);
    }

    private function alice(SiteKernel $site): LocalActor
    {
        $alice = $site->service(SiteActors::class)->byUsername('alice');
        self::assertInstanceOf(LocalActor::class, $alice);

        return $alice;
    }

    private function get(SiteKernel $site, string $path): Response
    {
        return $site->handle(Request::create($site->origin().$path));
    }
}
