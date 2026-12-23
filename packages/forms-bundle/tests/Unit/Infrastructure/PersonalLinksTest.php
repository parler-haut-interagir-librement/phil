<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\AccessLinks\Exception\AlreadyInvited;
use Phil\AccessLinks\TokenHasher;
use Phil\FormsBundle\Application\CurrentSubject;
use Phil\FormsBundle\Application\HmacEmailDigester;
use Phil\FormsBundle\Application\LinkAccess;
use Phil\FormsBundle\Application\Submissions;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Infrastructure\AccessLinks\AccessLinksPersonalLinks;
use Phil\FormsBundle\Infrastructure\AccessLinks\LinkSchemaListener;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineFormRepository;
use Phil\FormsBundle\Infrastructure\Form\EntryType;
use Phil\FormsBundle\Infrastructure\Http\FormController;
use Phil\FormsBundle\Tests\Unit\Fixtures\Database;
use Phil\FormsBundle\Tests\Unit\Fixtures\Forms;
use Phil\FormsBundle\Tests\Unit\Fixtures\RecordingLogger;
use Phil\FormsBundle\Tests\Unit\Fixtures\SpamProtectionOption;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Forms as FormFactories;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * A personal link opens one form for one person, who answers once without signing in.
 */
#[CoversClass(AccessLinksPersonalLinks::class)]
#[CoversClass(LinkSchemaListener::class)]
#[CoversClass(LinkAccess::class)]
#[CoversClass(FormController::class)]
final class PersonalLinksTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineFormRepository $repository;

    private MockClock $clock;

    private RecordingLogger $logger;

    private AccessLinksPersonalLinks $links;

    private Form $form;

    private DateTimeImmutable $closesAt;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $store = new DbalInvitationStore($this->entityManager->getConnection());
        $this->entityManager->getEventManager()->addEventListener('postGenerateSchema', new LinkSchemaListener($store));
        new SchemaTool($this->entityManager)->updateSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $this->clock = new MockClock(new DateTimeImmutable('2026-12-01 12:00 UTC'));
        $this->closesAt = new DateTimeImmutable('2026-12-10 12:00 UTC');
        $this->logger = new RecordingLogger();

        $this->links = $this->links($store, new RequestContext(host: 'jeux.example', scheme: 'https'), $this->logger);
        $this->repository = new DoctrineFormRepository($this->entityManager);
        $this->form = Forms::registration();
        $this->repository->save($this->form);
    }

    private function links(DbalInvitationStore $store, RequestContext $context, ?RecordingLogger $logger): AccessLinksPersonalLinks
    {
        $routes = new RouteCollection();
        $routes->add('phil_forms_form', new Route('/forms/{key}'));

        return new AccessLinksPersonalLinks($store, new TokenHasher(str_repeat('k', 32)), new UrlGenerator($routes, $context), $this->clock, $logger);
    }

    public function testOnTheMachineOfADeveloperAndWithoutALogger(): void
    {
        $links = $this->links(new DbalInvitationStore($this->entityManager->getConnection()), new RequestContext(host: 'localhost'), null);
        $url = $links->invite($this->form, 'member-7', $this->closesAt);
        self::assertStringStartsWith('http://localhost/forms/inscription?token=', $url);

        $entry = $this->form->submit(Forms::values(), $this->clock->now());
        $this->clock->modify('2026-12-11 12:00 UTC');
        $links->answered($this->form, $this->token($url), $entry);
        self::assertNull($links->open($this->form, $this->token($url)));
    }

    public function testTheTablesOfTheLinksJoinTheSchema(): void
    {
        $tables = array_map(static fn (Table $table): string => $table->getObjectName()->toString(), new SchemaTool($this->entityManager)->getSchemaFromMetadata([])->getTables());

        self::assertContains(DbalInvitationStore::INVITATION_TABLE, $tables);
        self::assertContains(DbalInvitationStore::LINK_TABLE, $tables);
    }

    public function testTheEntryIsAboutTheRecipientWhoeverIsSignedIn(): void
    {
        $url = $this->links->invite($this->form, 'member-7', $this->closesAt);
        self::assertStringStartsWith('https://jeux.example/forms/inscription?token=', $url);
        self::assertEquals(new LinkAccess('member-7', false), $this->links->open($this->form, $this->token($url)));

        $page = $this->visit($url);
        self::assertSame([200, 'open'], [$page->getStatusCode(), $page->getContent()]);
        $this->assertGuarded($page);

        $sent = $this->visit($url, Forms::values());
        self::assertSame(303, $sent->getStatusCode());
        self::assertSame('/forms/inscription?sent=1', $sent->headers->get('Location'), 'the token leaves the address');
        $this->assertGuarded($sent);
        $entries = $this->repository->entries($this->form);
        self::assertCount(1, $entries);
        self::assertSame('member-7', $entries[0]->subject);
        self::assertEquals(new LinkAccess('member-7', true), $this->links->open($this->form, $this->token($url)));
        self::assertSame(1, $this->links->of($this->form)->counts('phil_forms:inscription')->responded);

        $again = $this->visit($url, Forms::values());
        self::assertSame([200, 'answered'], [$again->getStatusCode(), $again->getContent()]);
        self::assertCount(1, $this->repository->entries($this->form), 'a link answers once');
    }

    public function testALinkThatOpensNothingIsNotFound(): void
    {
        $other = Forms::registration('autre');
        $this->repository->save($other);
        $token = $this->token($this->links->invite($other, 'member-7', $this->closesAt));
        self::assertNull($this->links->open($this->form, $token), 'the link of another form');
        self::assertNull($this->links->open($this->form, 'nonsense'));

        $this->expectException(NotFoundHttpException::class);
        $this->visit('/forms/inscription?token='.$token);
    }

    public function testAClosedLinkShowsItsAnswerOnlyIfThereIsOne(): void
    {
        $expires = $this->closesAt->modify('+1 month');
        $library = $this->links->of($this->form);
        $campaign = AccessLinksPersonalLinks::campaign($this->form);
        $silent = $library->invite($campaign, 'member-1', $this->closesAt, $expires)->token;
        $answered = $library->invite($campaign, 'member-2', $this->closesAt, $expires)->token;
        $library->respond($answered, 'entry');
        $this->clock->modify('2026-12-11 12:00 UTC');

        self::assertNull($this->links->open($this->form, $silent));
        self::assertEquals(new LinkAccess('member-2', true), $this->links->open($this->form, $answered));
    }

    public function testALinkClosedMeanwhileKeepsTheEntryAndIsLogged(): void
    {
        $token = $this->token($this->links->invite($this->form, 'member-7', $this->closesAt));
        $entry = $this->form->submit(Forms::values(), $this->clock->now());
        $this->clock->modify('2026-12-11 12:00 UTC');

        $this->links->answered($this->form, $token, $entry);

        self::assertCount(1, $this->logger->logged);
        self::assertStringStartsWith('warning Entry {entry} of form "{form}" was kept, but its link not marked as answered: {reason} {"entry":"'.$entry->id.'","form":"inscription","reason":"', $this->logger->logged[0]);
        self::assertStringNotContainsString($token, $this->logger->logged[0]);
    }

    public function testAPersonIsInvitedOnceToAForm(): void
    {
        $this->links->invite($this->form, 'member-7', $this->closesAt);

        $this->expectException(AlreadyInvited::class);
        $this->links->invite($this->form, 'member-7', $this->closesAt);
    }

    public function testWithoutALinkThePageIsAsBefore(): void
    {
        $page = $this->visit('/forms/inscription');
        self::assertSame([200, 'open'], [$page->getStatusCode(), $page->getContent()]);
        self::assertFalse($page->headers->has('Referrer-Policy'));
        self::assertFalse($page->headers->has('X-Robots-Tag'));

        $this->visit('/forms/inscription', Forms::values());
        self::assertSame('signed-in', $this->repository->entries($this->form)[0]->subject);

        self::assertSame(200, $this->visit('/forms/inscription?token=nonsense', links: false)->getStatusCode(), 'no links configured, the parameter means nothing');
    }

    private function assertGuarded(Response $response): void
    {
        self::assertSame(['no-store, private', 'same-origin', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('Referrer-Policy'), $response->headers->get('X-Robots-Tag')]);
    }

    private function token(string $url): string
    {
        return substr($url, (int) strrpos($url, '=') + 1);
    }

    /**
     * @param array<string, string|bool>|null $values
     */
    private function visit(string $url, ?array $values = null, bool $links = true): Response
    {
        $subject = new class implements CurrentSubject {
            public function current(): string
            {
                return 'signed-in';
            }
        };
        $factory = FormFactories::createFormFactoryBuilder()->addExtension(new HttpFoundationExtension())->addTypeExtension(new SpamProtectionOption())->addType(new EntryType())->getFormFactory();
        $controller = new FormController($this->repository, new Submissions($this->repository, $this->clock, new HmacEmailDigester('key')), $factory, new Environment(new ArrayLoader(['page' => '{{ answered ? "answered" : "open" }}'])), 'page', null, $subject, $links ? $this->links : null);

        return $controller(null === $values ? Request::create($url) : Request::create($url, 'POST', ['phil_form' => $values]), 'inscription');
    }
}
