<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Override;
use Phil\DevTools\Testing\QueryBudget;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\Spaces\Contract\SpaceStoreInterface;
use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\Spaces\SpaceState;
use Phil\SpacesBundle\Application\SpaceAccess;
use Phil\SpacesBundle\Domain\Model\StoredSpace;
use Phil\SpacesBundle\Infrastructure\Http\SpaceModulesController;
use Phil\SpacesBundle\Infrastructure\RequestSpaceStore;
use Phil\SpacesBundle\Tests\Functional\App\TestKernel;
use Phil\SpacesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The bundle in an application whose spaces are the groups of phil/groups-bundle: its table, its rights and its pages,
 * over HTTP and without JavaScript.
 */
#[CoversNamespace('Phil\SpacesBundle')]
final class SpacesTest extends WebTestCase
{
    use QueryBudget;

    private const array CHANGES = ['/modules/forum/enable', '/modules/meetings/disable', '/modules/forum/settings', '/modules/forum/permissions', '/tabs/reset', '/tabs/forum/move'];

    private KernelBrowser $client;

    private string $chess;

    private string $go;

    /** The last person who asked for a page, whose session the client holds. */
    private string $last = '';

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient(['environment' => 'test']);
        $this->client->disableReboot();

        $kernel = self::$kernel;
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
        $groups = $this->service(Groups::class);
        $this->chess = $groups->create('ada', 'chess', 'Chess', joinPolicy: JoinPolicy::Open)->id();
        $groups->join($this->chess, 'bob');
        $this->go = $groups->create('cleo', 'go', 'Go', joinPolicy: JoinPolicy::Request)->id();
        $groups->join($this->go, 'bob');
    }

    public function testTheTableIsThatOfTheMapping(): void
    {
        $entityManager = $this->service(EntityManagerInterface::class);
        self::assertSame([], new SchemaValidator($entityManager)->validateMapping());
        self::assertSame([], new SchemaValidator($entityManager)->getUpdateSchemaList());
    }

    public function testTheModulesOfTheConfigurationThenOfTheServices(): void
    {
        self::assertSame(['forum', 'calendar', 'gallery', 'wiki', 'lessons', 'meetings'], array_keys($this->service(ModuleRegistry::class)->all()));
    }

    public function testWhoSeesThePagesOfAGroup(): void
    {
        foreach (['/modules', '/modules/forum/settings', '/modules/forum/permissions'] as $path) {
            $statuses = [];

            foreach (['', 'zoe', 'bob', 'cleo', 'ada', 'root'] as $name) {
                $statuses[$name] = [$this->get('/spaces/group/'.$this->chess.$path, $name)->getStatusCode(), $this->get('/spaces/group/none'.$path, $name)->getStatusCode()];
            }

            // Only the staff, admitted everywhere, learns that a group does not exist.
            self::assertSame(['' => [401, 401], 'zoe' => [403, 403], 'bob' => [403, 403], 'cleo' => [403, 403], 'ada' => [200, 403], 'root' => [200, 404]], $statuses, $path);
        }
    }

    public function testNobodyElseChangesAGroup(): void
    {
        $before = $this->rows();

        foreach (self::CHANGES as $path) {
            foreach (['' => 401, 'zoe' => 403, 'bob' => 403, 'cleo' => 403] as $name => $status) {
                self::assertSame($status, $this->post('/spaces/group/'.$this->chess.$path, ['version' => '1', 'move' => 'up', 'complete' => '1'], $name)->getStatusCode());
            }

            self::assertSame(400, $this->post('/spaces/group/'.$this->chess.$path, ['version' => '1', 'move' => 'up', 'complete' => '1', '_token' => 'wrong'], 'ada')->getStatusCode());
            self::assertSame(405, $this->get('/spaces/group/'.$this->chess.str_replace(['settings', 'permissions'], 'enable', $path), 'ada')->getStatusCode());

            foreach (['group/none', 'course/'.$this->chess] as $space) {
                self::assertSame(404, $this->post('/spaces/'.$space.$path, ['version' => '0', 'move' => 'up', 'complete' => '1', '_token' => $this->token('root')], 'root')->getStatusCode());
            }
        }

        self::assertSame($before, $this->rows());
    }

    public function testAGroupTurnsAModuleOnAndSetsIt(): void
    {
        $page = $this->page('/modules');
        self::assertSame(['Forum <i>', 'module.calendar', 'Gallery', 'Wiki', 'Meetings'], $page->filter('h2')->each(static fn (Crawler $title): string => $title->text()));
        self::assertSame('/groups/chess', $page->filter('main p > a')->attr('href'));
        self::assertCount(1, $page->filter('a[href="#main"]'));

        $this->client->submit($page->selectButton('Turn on Forum <i>')->form());
        self::assertSame(303, $this->client->getResponse()->getStatusCode());
        self::assertSame('The module is on.', $this->client->followRedirect()->filter('[role=status]')->text());

        $form = $this->page('/modules/forum/settings')->selectButton('Save')->form();
        $this->client->submit($form, ['settings[posts_per_page]' => '50']);
        self::assertSame(303, $this->client->getResponse()->getStatusCode());
        // The same page, sent again from a tab left open.
        $this->client->submit($form, ['settings[posts_per_page]' => '60']);
        self::assertSame(409, $this->client->getResponse()->getStatusCode());
        self::assertSame(50, $this->service(Spaces::class)->view($this->space())->setting('forum', 'posts_per_page'));

        $form = $this->page('/modules/meetings/permissions')->selectButton('Save')->form(['roles[meetings.manage][2]' => 'member']);
        $this->client->submit($form);
        self::assertSame(['meetings.manage' => ['organizer', 'co_organizer', 'member']], $this->service(Spaces::class)->state($this->space())->roles);
    }

    /**
     * A right follows the module and the membership of the moment, in the templates as in the pages.
     */
    public function testAPermissionFollowsTheModuleAndTheGroup(): void
    {
        $read = fn (string $name): string => (string) $this->get('/space?id='.$this->chess, $name)->getContent();
        self::assertSame(['manages listens meetings', 'reads listens meetings', 'reads listens meetings'], array_map($read, ['ada', 'bob', 'zoe']));

        $spaces = $this->service(Spaces::class);
        $spaces->enable($this->space(), 'forum');
        self::assertSame('reads posts forum,meetings', $read('bob'));
        $this->service(Groups::class)->changeRole($this->chess, 'ada', 'bob', GroupRole::Organizer);
        self::assertSame(200, $this->get('/spaces/group/'.$this->chess.'/modules', 'bob')->getStatusCode());
        $spaces->disable($this->space(), 'meetings');
        self::assertSame('reads listens forum', $read('bob'));
        $this->service(Groups::class)->leave($this->chess, 'bob');
        self::assertSame(403, $this->get('/spaces/group/'.$this->chess.'/modules', 'bob')->getStatusCode());
    }

    public function testARequestToJoinGivesNoRole(): void
    {
        $user = World::user('bob');
        $access = $this->service(SpaceAccess::class);
        $this->service(Spaces::class)->enable($go = new SpaceRef('group', $this->go), 'forum');
        self::assertFalse($access->allows($user, 'forum.post', $go));
        $this->service(Groups::class)->approve($this->go, 'cleo', 'bob');
        self::assertTrue($access->allows($user, 'forum.post', $go));
        self::assertFalse($access->manages($user, $go));
    }

    public function testADeletedGroupLeavesNoRow(): void
    {
        self::assertSame(2, $this->rows());
        $this->service(Groups::class)->delete($this->chess, 'ada');
        self::assertSame(1, $this->rows());
    }

    public function testAPageReadsItsSpaceOnce(): void
    {
        $this->reset();
        // The group for its roles, its label and its address, and its space.
        $this->assertQueryBudget(6, fn (): Response => $this->get('/spaces/group/'.$this->chess.'/modules/forum/permissions', 'ada'));
        $store = $this->service(SpaceStoreInterface::class);
        $this->reset();
        $this->assertQueryBudget(1, function () use ($store): void {
            $store->find($this->space());
            $store->find($this->space());
        });
    }

    /**
     * What a worker or FrankenPHP does between two messages or requests.
     */
    public function testTheMemoryEndsWithTheRequest(): void
    {
        $store = $this->service(SpaceStoreInterface::class);
        $version = $store->find($this->space())?->version;
        self::assertSame(1, $version);
        $this->service(EntityManagerInterface::class)->getConnection()->executeStatement('DELETE FROM '.StoredSpace::TABLE);
        self::assertSame(1, $store->find($this->space())?->version);
        $this->reset();
        self::assertNull($store->find($this->space()));
    }

    /**
     * A page that has nothing to do with the spaces, even when it asks for a role.
     */
    public function testAPageWithoutSpacesOpensNothing(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => 'test']);
        $this->client->disableReboot();
        self::assertSame('signed in', $this->get('/groups/chess', 'ada')->getContent());

        foreach ([Spaces::class, ModuleRegistry::class] as $service) {
            self::assertFalse($this->client->getContainer()->initialized($service), $service);
        }
    }

    public function testThePagesInFrench(): void
    {
        $this->client->request('GET', '/spaces/group/'.$this->chess.'/modules', server: ['PHP_AUTH_USER' => 'ada', 'PHP_AUTH_PW' => 'unused', 'HTTP_ACCEPT_LANGUAGE' => 'fr']);
        self::assertSame('Modules de Chess', $this->client->getCrawler()->filter('h1')->text());
        self::assertSame('fr', $this->client->getCrawler()->filter('html')->attr('lang'));
    }

    #[DataProvider('smallerApplications')]
    public function testTheServicesWithoutThePages(string $environment): void
    {
        self::ensureKernelShutdown();
        $kernel = self::bootKernel(['environment' => $environment]);
        self::assertInstanceOf(TestKernel::class, $kernel);

        if ('memory' !== $environment) {
            $kernel->resetDatabase();
        }

        $space = new SpaceRef('group', 'chess');
        $this->service(Spaces::class)->enable($space, 'forum');
        self::assertSame(1, $this->service(RequestSpaceStore::class)->find($space)?->version);
        self::assertTrue($this->service(Spaces::class)->view($space)->isActive('forum'));
        self::assertFalse(self::getContainer()->has(SpaceModulesController::class));

        $this->expectException(ConcurrentModification::class);
        $this->service(SpaceStoreInterface::class)->save(new SpaceState($space, 1), 0);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function smallerApplications(): iterable
    {
        yield 'FrameworkBundle alone' => ['memory'];
        yield 'with Doctrine' => ['bare'];
        yield 'with everything, the pages off' => ['without_pages'];
    }

    public function testThePagesNeedTheCsrfProtection(): void
    {
        self::ensureKernelShutdown();
        $this->expectException(ServiceNotFoundException::class);
        $this->expectExceptionMessageMatches('/SpaceGuard" has a dependency on a non-existent service "security\.csrf\.token_manager"/');
        self::bootKernel(['environment' => 'without_csrf']);
    }

    private function space(): SpaceRef
    {
        return new SpaceRef('group', $this->chess);
    }

    private function get(string $path, string $name): Response
    {
        return $this->send('GET', $path, [], $name);
    }

    /**
     * @param array<string, string> $form
     */
    private function post(string $path, array $form, string $name): Response
    {
        return $this->send('POST', $path, $form, $name);
    }

    /**
     * @param array<string, string> $form
     */
    private function send(string $method, string $path, array $form, string $name): Response
    {
        $this->client->setServerParameters([]);

        if ($name !== $this->last) {
            $this->client->getCookieJar()->clear();
            $this->last = $name;
        }

        $this->client->request($method, $path, $form, server: '' === $name ? [] : ['PHP_AUTH_USER' => $name, 'PHP_AUTH_PW' => 'unused']);

        return $this->client->getResponse();
    }

    private function page(string $path): Crawler
    {
        $this->client->setServerParameters(['PHP_AUTH_USER' => 'ada', 'PHP_AUTH_PW' => 'unused']);

        return $this->client->request('GET', '/spaces/group/'.$this->chess.$path);
    }

    private function token(string $name): string
    {
        $this->get('/spaces/group/'.$this->chess.'/modules', $name);

        return (string) $this->client->getCrawler()->filter('input[name=_token]')->attr('value');
    }

    private function rows(): int
    {
        return $this->service(EntityManagerInterface::class)->getRepository(StoredSpace::class)->count();
    }

    private function reset(): void
    {
        $resetter = self::getContainer()->get('services_resetter');
        self::assertInstanceOf(ResetInterface::class, $resetter);
        $resetter->reset();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
