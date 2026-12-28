<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBuilderUi\Application\MenuEditor;
use Phil\MenuBuilderUi\Domain\Enum\Move;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MenuBuilderUi\Tests\Functional\App\GameDestinations;
use Phil\MenuBuilderUi\Tests\Functional\App\TestKernel;
use Phil\MenuBundle\Application\MenuContext;
use Phil\MenuBundle\Application\Menus;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The editor in an application with security, sessions, CSRF tokens, Doctrine and phil/menu-bundle.
 */
#[CoversNothing]
final class EditorTest extends WebTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel(\is_string($options['environment'] ?? null) ? $options['environment'] : 'test', true);
    }

    protected function tearDown(): void
    {
        GameDestinations::$isDown = false;
        parent::tearDown();
        // The kernel leaves its exception handler behind.
        restore_exception_handler();
    }

    public function testAMenuIsEditedWithoutAScriptThenShownToThePublic(): void
    {
        $client = $this->client('admin');
        self::assertSame(['Home', 'Games'], $this->shown($client, 'header'));

        $page = $client->request('GET', '/admin/menus/');
        self::assertSame(['Main menu', 'Footer'], $page->filter('li a')->each(static fn (Crawler $link): string => $link->text()));

        $page = $client->click($page->selectLink('Main menu')->link());
        self::assertSame(['home', 'game:1'], $page->filter('.phil-menu-entry select option[selected]')->each(static fn (Crawler $option): ?string => $option->attr('value')));

        $form = $page->filter('button[value="add"]')->form();
        $client->submit($form, ['new_destination' => 'mastodon']);
        $page = $client->getCrawler();
        $client->submit($page->filter('.phil-menu-entry')->last()->filter('button[data-move="in"]')->form());
        $client->submit($client->getCrawler()->filter('button[value="save"]')->form());
        self::assertResponseRedirects('/admin/menus/main?done=saved', 303);

        $page = $client->followRedirect();
        self::assertSame('The menu is saved. The public sees it now.', $page->filter('[role="status"]')->text());
        self::assertSame(['Accueil', 'Jeux', 'Mastodon'], $this->shown($client, 'header', 'fr'));
        self::assertSame('https://social.example/@site', $client->getCrawler()->filter('header li li a')->attr('href'));

        $client->request('GET', '/admin/menus/main');
        $client->submit($client->getCrawler()->filter('details button')->form());
        self::assertResponseRedirects('/admin/menus/main?done=reset', 303);
        self::assertSame(['Home', 'Games'], $this->shown($client, 'header'));
    }

    public function testAPageOpenedBeforeAResetCannotSave(): void
    {
        $client = $this->client('admin');
        $save = $client->request('GET', '/admin/menus/main')->filter('button[value="save"]')->form();
        $client->submit($save);
        $stale = $client->followRedirect()->filter('button[value="save"]')->form();
        $client->submit($client->getCrawler()->filter('details button')->form());
        $client->submit($stale);

        self::assertResponseStatusCodeSame(409);
    }

    public function testWithoutSecuritysAgreementNothingIsShownNorChanged(): void
    {
        foreach ([[null, 401], ['member', 403]] as [$person, $code]) {
            foreach ([['GET', '/admin/menus/'], ['GET', '/admin/menus/main'], ['POST', '/admin/menus/main'], ['POST', '/admin/menus/main/reset']] as [$method, $path]) {
                self::ensureKernelShutdown();
                $client = $this->client($person);
                $client->request($method, $path);
                self::assertResponseStatusCodeSame($code, $method.' '.$path);
            }
        }
    }

    public function testAVoterDecidesForEachMenu(): void
    {
        $client = $this->client('editor', 'voter');
        self::assertSame('1', $client->request('GET', '/admin/menus/')->filter('#overridden')->text(), 'The template of the application comes first.');
        $client->request('GET', '/admin/menus/footer');
        self::assertResponseIsSuccessful();
        $client->request('GET', '/admin/menus/main');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/admin/menus/main/reset');
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, int}>
     */
    public static function forged(): iterable
    {
        yield 'no token' => ['', ['_token' => ''], 403];
        yield 'another token' => ['', ['_token' => 'forged'], 403];
        yield 'a reset without a token' => ['/reset', ['_token' => ''], 403];
        yield 'entries that are a text' => ['', ['entries' => 'a'], 400];
        yield 'an action that is a list' => ['', ['action' => ['save']], 400];
        yield 'a token that is a list' => ['', ['_token' => ['a']], 400];
        yield 'a revision that is a text' => ['', ['revision' => 'a'], 400];
        yield 'a revision that is a list' => ['/reset', ['revision' => ['1']], 400];
        yield 'a destination not offered' => ['', ['entries' => ['a' => ['label' => ['en' => 'A'], 'destination' => 'admin:secret']]], 422];
        yield 'the end missing' => ['', ['complete' => null], 422];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('forged')]
    public function testAForgedFormIsRefusedNeverAnError(string $path, array $fields, int $code): void
    {
        $client = $this->client('admin');
        $token = $client->request('GET', '/admin/menus/main')->filter('input[name="_token"]')->attr('value');
        $client->request('POST', '/admin/menus/main'.$path, [...['_token' => $token, 'revision' => '0', 'action' => 'save', 'complete' => '1'], ...$fields]);

        self::assertResponseStatusCodeSame($code);
        $menu = $this->editor()->menu('main');
        self::assertNotNull($menu);
        self::assertFalse($this->editor()->open($menu)->isStored);
    }

    public function testAnAddressInPlaceOfAnIdentifierIsNoDestination(): void
    {
        $client = $this->client('admin');
        $token = $client->request('GET', '/admin/menus/footer')->filter('input[name="_token"]')->attr('value');
        $client->request('POST', '/admin/menus/footer', ['_token' => $token, 'revision' => '0', 'action' => 'save', 'complete' => '1', 'entries' => ['a' => ['depth' => '0', 'label' => ['en' => '<b>A</b>'], 'destination' => 'javascript:alert(1)//']]]);

        self::assertResponseStatusCodeSame(303);
        self::assertSame([], $this->shown($client, 'footer'));
    }

    public function testHostileTitlesAreTexts(): void
    {
        $client = $this->client('admin');
        $page = $client->request('GET', '/admin/menus/footer');
        $client->submit($page->filter('button[value="add"]')->form(), ['new_destination' => 'game:2']);
        $page = $client->submit($client->getCrawler()->filter('button[value="preview"]')->form());

        self::assertCount(0, $page->filter('img, script'));
        self::assertSame(GameDestinations::HOSTILE, $page->filter('.phil-menu-entry strong')->text());

        $client->submit($page->filter('button[value="save"]')->form());
        self::assertSame([GameDestinations::HOSTILE], $this->shown($client, 'footer'));
        self::assertCount(0, $client->getCrawler()->filter('img'));
    }

    public function testAProviderThatFailsLeavesTheSiteUp(): void
    {
        $client = $this->client('admin');
        $client->submit($client->request('GET', '/admin/menus/main')->filter('button[value="remove:'.$client->getCrawler()->filter('.phil-menu-entry')->first()->attr('data-key').'"]')->form());
        $client->submit($client->getCrawler()->filter('button[value="save"]')->form());
        self::assertSame(['Games'], $this->shown($client, 'header'));

        GameDestinations::$isDown = true;
        self::assertSame(['Home', 'Games'], $this->shown($client, 'header'));
    }

    public function testTheContainerFindsTheMenusAndTheDestinations(): void
    {
        $this->client(null);
        $editor = $this->editor();
        self::assertSame(['main', 'footer'], array_map(static fn (object $menu): string => $menu->name(), $editor->menus()));

        // A single MenuBuilder, a StoredMenu among them, is not taken for a default nobody chose.
        self::assertSame([], $editor->menu('footer')?->default(new MenuContext())->items);

        $menus = self::getContainer()->get('test.'.Menus::class);
        self::assertInstanceOf(Menus::class, $menus);
        self::assertSame('footer', $menus->get('footer', new MenuContext())->name);

        $destinations = self::getContainer()->get('test.'.Destinations::class);
        self::assertInstanceOf(Destinations::class, $destinations);
        self::assertSame(['home', 'contact', 'mastodon', 'game:1', 'game:2'], array_column($destinations->offer('', 'en', 50)->destinations, 'id'));
    }

    public function testAMenuIsEditedFromCodeAsTheDocumentationSays(): void
    {
        $this->client(null);
        $editor = $this->editor();

        $menu = $editor->menu('main');
        self::assertNotNull($menu);
        $draft = $editor->open($menu);
        $entry = $editor->newEntry('contact');
        $outline = $draft->outline->with($entry)->move($entry->key, Move::Up, $menu->maxLevels);
        $editor->save($menu, $outline, $draft->revision);

        self::assertSame(['Accueil', 'Nous écrire', 'Jeux'], array_column($menu->build(new MenuContext(locale: 'fr'))->items, 'label'));
    }

    public function testTheKeyOfTheMenusKeepsItsCollationInTheApplication(): void
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        self::assertContainsEquals(new BinaryKeysListener(), $entityManager->getEventManager()->getListeners(Events::loadClassMetadata));
    }

    private function client(?string $person, string $environment = 'test'): KernelBrowser
    {
        $client = self::createClient(['environment' => $environment], null === $person ? [] : ['PHP_AUTH_USER' => $person, 'PHP_AUTH_PW' => 'x']);
        // The database is in memory: it goes with its connection.
        $client->disableReboot();

        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        return $client;
    }

    private function editor(): MenuEditor
    {
        $editor = self::getContainer()->get(MenuEditor::class);
        self::assertInstanceOf(MenuEditor::class, $editor);

        return $editor;
    }

    /**
     * @return list<string>
     */
    private function shown(KernelBrowser $client, string $part, string $locale = 'en'): array
    {
        return $client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => $locale])->filter($part.' a')->each(static fn (Crawler $link): string => $link->text());
    }
}
