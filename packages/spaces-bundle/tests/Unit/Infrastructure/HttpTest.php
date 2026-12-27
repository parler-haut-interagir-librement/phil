<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Infrastructure;

use Closure;
use LogicException;
use Override;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\SpaceRef;
use Phil\SpacesBundle\Infrastructure\Http\ModuleLabels;
use Phil\SpacesBundle\Infrastructure\Http\ModuleList;
use Phil\SpacesBundle\Infrastructure\Http\SettingsForm;
use Phil\SpacesBundle\Infrastructure\Http\SpaceGuard;
use Phil\SpacesBundle\Infrastructure\Http\SpaceModulesController;
use Phil\SpacesBundle\Infrastructure\Security\SpaceVoter;
use Phil\SpacesBundle\Tests\Unit\Fixture\Clubs;
use Phil\SpacesBundle\Tests\Unit\Fixture\WatchedStore;
use Phil\SpacesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The pages through their routes and their templates, without a kernel.
 */
#[CoversClass(SpaceModulesController::class)]
#[CoversClass(SpaceGuard::class)]
#[CoversClass(ModuleList::class)]
#[CoversClass(ModuleLabels::class)]
#[CoversClass(SettingsForm::class)]
final class HttpTest extends TestCase
{
    private const array ROUTES = [
        ['GET', '/modules'],
        ['POST', '/modules/forum/enable'],
        ['POST', '/modules/gallery/disable'],
        ['GET', '/modules/forum/settings'],
        ['POST', '/modules/forum/settings'],
        ['GET', '/modules/forum/permissions'],
        ['POST', '/modules/forum/permissions'],
        ['POST', '/tabs/gallery/move'],
        ['POST', '/tabs/reset'],
    ];

    private const string SETTINGS = '/modules/forum/settings';

    private const string PERMISSIONS = '/modules/forum/permissions';

    private World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World();
    }

    /**
     * Every route, and everyone who does not manage this very space, the manager of another one included.
     */
    #[DataProvider('strangers')]
    public function testNobodyElseEntersNorChangesAnything(string $method, string $path, string $as, string $space): void
    {
        $form = ['_token' => World::TOKEN, 'version' => '0', 'move' => 'up', 'complete' => '1'];

        try {
            $this->world->request($method, '/group/'.$space.$path, 'POST' === $method ? $form : [], $as);
            self::fail('The page opened.');
        } catch (AccessDeniedException $accessDeniedException) {
            self::assertSame([SpaceVoter::MANAGE], $accessDeniedException->getAttributes());
            self::assertEquals(new SpaceRef('group', $space), $accessDeniedException->getSubject());
        }

        self::assertSame(0, $this->world->store->saves);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function strangers(): iterable
    {
        foreach (self::ROUTES as [$method, $path]) {
            foreach (['' => 'chess', 'zoe' => 'chess', 'bob' => 'chess', 'cleo' => 'chess', 'ada' => 'none'] as $as => $space) {
                yield \sprintf('%s %s by "%s" in %s', $method, $path, $as, $space) => [$method, $path, $as, $space];
            }
        }
    }

    /**
     * Staff admitted everywhere learns that a space does not exist, and leaves no row behind.
     */
    #[DataProvider('routes')]
    public function testASpaceThatDoesNotExist(string $method, string $path): void
    {
        $staff = new class implements VoterInterface {
            public function vote(TokenInterface $token, mixed $subject, array $attributes, ?Vote $vote = null): int
            {
                return self::ACCESS_GRANTED;
            }
        };
        $this->world = new World([$staff]);
        $form = 'POST' === $method ? ['_token' => World::TOKEN, 'version' => '0', 'move' => 'up', 'complete' => '1'] : [];

        foreach (['/group/none', '/course/chess', '/group/'.str_repeat('a', 300)] as $space) {
            $this->refused(NotFoundHttpException::class, 'No such space.', fn (): Response => $this->world->request($method, $space.$path, $form));
        }

        self::assertSame(0, $this->world->store->saves);
        self::assertSame('GET' === $method ? 200 : 303, $this->world->request($method, '/group/go'.('/modules/gallery/disable' === $path || '/tabs/gallery/move' === $path ? '/tabs/reset' : $path), $form)->getStatusCode());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routes(): iterable
    {
        foreach (self::ROUTES as [$method, $path]) {
            yield $method.' '.$path => [$method, $path];
        }
    }

    #[DataProvider('routes')]
    public function testAFormWithoutItsToken(string $method, string $path): void
    {
        if ('GET' === $method) {
            self::assertSame(200, $this->world->request($method, '/group/chess'.$path)->getStatusCode());

            return;
        }

        foreach ([[], ['_token' => 'wrong']] as $token) {
            $this->refused(BadRequestHttpException::class, 'The CSRF token is not valid.', fn (): Response => $this->world->request('POST', '/group/chess'.$path, $token + ['version' => '0', 'move' => 'up', 'complete' => '1']));
        }

        self::assertSame(0, $this->world->store->saves);
    }

    /**
     * What someone else changed since the page was shown is not written over.
     */
    #[DataProvider('posts')]
    public function testAPageShownBeforeAnotherChange(string $path): void
    {
        $this->world->spaces->enable($this->world->chess, 'gallery');
        $this->world->spaces->enable($this->world->chess, 'wiki');
        $this->world->spaces->reorderTabs($this->world->chess, ['wiki']);

        $form = ['move' => 'down', 'complete' => '1'];

        foreach ([$form + ['version' => '2'], $form + ['version' => '-1'], ['reset' => '1', 'version' => '2'] + $form] as $sent) {
            $response = $this->world->post($path, $sent);
            self::assertSame(409, $response->getStatusCode());
            self::assertSame('Someone changed this space while you were here. Check what is below, then try again.', $this->page($response)->filter('[role=alert]')->text());
            self::assertSame('3', $this->page($response)->filter('input[name=version]')->attr('value'));
        }

        self::assertSame(409, $this->world->request('POST', '/group/chess'.$path, $form + ['_token' => World::TOKEN])->getStatusCode(), 'no version');
        self::assertSame([3, 3], [$this->world->state()->version, $this->world->store->saves]);
        $this->expectException(BadRequestException::class);
        $this->world->post($path, $form + ['version' => 'last']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function posts(): iterable
    {
        foreach (self::ROUTES as [$method, $path]) {
            if ('POST' === $method) {
                yield $path => [$path];
            }
        }
    }

    public function testTheModulesOfASpace(): void
    {
        $response = $this->world->request('GET', '/group/chess/modules');
        $page = $this->page($response);

        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('Modules of '.Clubs::HOSTILE, $page->filter('h1')->text());
        self::assertSame('Modules of '.Clubs::HOSTILE, $page->filter('title')->text());
        self::assertSame(['Back to '.Clubs::HOSTILE, '/clubs/chess'], [$page->filter('p > a')->text(), $page->filter('p > a')->attr('href')]);
        self::assertCount(0, $page->filter('[role=alert], [role=status]'));
        self::assertSame(['Forum <i>', 'Calendar', 'Gallery', 'Wiki'], $page->filter('h2')->each(static fn (Crawler $title): string => $title->text()));
        self::assertSame(['Off.', 'Off. Turn on first: Forum <i>.', 'Off.', 'Off.'], $this->states($page));
        self::assertSame(['Turn on Forum <i>', 'Turn on Gallery', 'Turn on Wiki'], $this->buttons($page));
        self::assertSame(['/group/chess/modules/forum/settings', '/group/chess/modules/forum/permissions', '/group/chess/modules/calendar/permissions'], $page->filter('li a')->each(static fn (Crawler $link): ?string => $link->attr('href')));
        self::assertSame(['Settings of Forum <i>', 'Permissions of Forum <i>', 'Permissions of Calendar'], $page->filter('li a')->each(static fn (Crawler $link): string => $link->text()));
        self::assertStringContainsString('<html lang="en">', (string) $response->getContent());
        self::assertStringNotContainsString('<script>', (string) $response->getContent());
        self::assertStringNotContainsString('<i>', (string) $response->getContent());
    }

    public function testASpaceWithoutAPageOfItsOwnNorAModule(): void
    {
        $this->world = new World(clubs: new Clubs('team'));
        $this->world->clubs->urls = [];

        $page = $this->page($this->world->request('GET', '/team/chess/modules'));

        self::assertCount(0, $page->filter('p > a'));
        self::assertSame(['Gallery', 'Wiki'], $page->filter('h2')->each(static fn (Crawler $title): string => $title->text()));
    }

    public function testAModuleIsTurnedOnThenOffFromThePage(): void
    {
        $response = $this->submit('/modules', 'Turn on Forum <i>');
        self::assertSame([303, '/group/chess/modules?done=enabled#phil-spaces-module-forum'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertTrue($this->world->state()->isEnabled('forum'));

        $page = $this->page($this->world->request('GET', '/group/chess/modules?done=enabled'));
        self::assertSame('The module is on.', $page->filter('[role=status]')->text());
        self::assertSame('-1', $page->filter('#phil-spaces-module-forum')->attr('tabindex'));
        $this->submit('/modules', 'Turn on Calendar');
        $page = $this->page($this->world->request('GET', '/group/chess/modules'));
        self::assertSame(['On. To turn it off, first turn off: Calendar.', 'On.', 'Off.', 'Off.'], $this->states($page));
        self::assertSame(['Turn off Calendar', 'Turn on Gallery', 'Turn on Wiki', 'Move Forum <i> down', 'Move Calendar up'], $this->buttons($page));

        $response = $this->submit('/modules', 'Turn off Calendar');
        self::assertSame('/group/chess/modules?done=disabled#phil-spaces-module-calendar', $response->headers->get('Location'));
        self::assertFalse($this->world->state()->isEnabled('calendar'));
    }

    /**
     * The page does not offer it, a form written by hand asks for it.
     */
    public function testAChangeTheModulesDoNotAllow(): void
    {
        $response = $this->world->post('/modules/calendar/enable');
        self::assertSame([422, 'This module needs another one, which is off. Turn that one on first.'], [$response->getStatusCode(), $this->page($response)->filter('[role=alert]')->text()]);
        $this->world->post('/modules/forum/enable');
        $this->world->post('/modules/calendar/enable');

        $response = $this->world->post('/modules/forum/disable');
        self::assertSame([422, 'Another module needs this one. Turn that one off first.'], [$response->getStatusCode(), $this->page($response)->filter('[role=alert]')->text()]);
        self::assertTrue($this->world->state()->isEnabled('forum'));
    }

    public function testAModuleWaitingForAnother(): void
    {
        $this->world->post('/modules/forum/enable');
        $this->world->post('/modules/calendar/enable');

        $forum = $this->world->state()->module('forum');
        self::assertNotNull($forum);
        $this->world->store->save($this->world->state()->withModule('forum', $forum->withEnabled(false))->withVersion(3), 2);
        $this->world->memory->reset();

        $page = $this->page($this->world->request('GET', '/group/chess/modules'));

        self::assertSame(['Off.', 'On. It shows nothing until these are on: Forum <i>.', 'Off.', 'Off.'], $this->states($page));
        self::assertSame(['Turn on Forum <i>', 'Turn off Calendar', 'Turn on Gallery', 'Turn on Wiki'], $this->buttons($page));
    }

    #[DataProvider('addressesOfNothing')]
    public function testAnAddressOfNothing(string $method, string $path, string $message): void
    {
        $this->refused(NotFoundHttpException::class, $message, fn (): Response => $this->world->request($method, '/group/chess'.$path, ['_token' => World::TOKEN, 'version' => '0', 'move' => 'up', 'complete' => '1']));
        self::assertSame(0, $this->world->store->saves);
    }

    /**
     * @return iterable<array{string, string, string}>
     */
    public static function addressesOfNothing(): iterable
    {
        // Of another kind of space, then installed nowhere.
        foreach (['lessons', 'none'] as $module) {
            yield ['POST', '/modules/'.$module.'/enable', 'No such module.'];
            yield ['POST', '/modules/'.$module.'/disable', 'No such module.'];
            yield ['GET', '/modules/'.$module.'/settings', 'No such module.'];
            yield ['POST', '/modules/'.$module.'/permissions', 'No such module.'];
            yield ['POST', '/tabs/'.$module.'/move', 'No such module.'];
        }

        yield ['GET', '/modules/gallery/settings', 'This module has no setting.'];
        yield ['POST', '/modules/gallery/settings', 'This module has no setting.'];
        yield ['GET', '/modules/gallery/permissions', 'This module has no permission.'];
    }

    public function testTheSettingsAsFields(): void
    {
        $page = $this->page($this->world->request('GET', '/group/chess/modules/forum/settings'));

        self::assertSame(['Settings of Forum <i>', 'Settings of Forum <i> – '.Clubs::HOSTILE], [$page->filter('h1')->text(), $page->filter('title')->text()]);
        self::assertSame(['Posts per page', 'Open', 'Motto <u>', 'Welcome', 'Sort'], $page->filter('label')->each(static fn (Crawler $label): string => $label->text()));
        self::assertSame(['20', '5', '100'], [$page->filter('#phil-spaces-setting-posts_per_page')->attr('value'), $page->filter('#phil-spaces-setting-posts_per_page')->attr('min'), $page->filter('#phil-spaces-setting-posts_per_page')->attr('max')]);
        self::assertCount(1, $page->filter('#phil-spaces-setting-open[checked]'));
        // 255 characters are one line, 256 a field of several.
        self::assertCount(1, $page->filter('input#phil-spaces-setting-motto'));
        self::assertCount(1, $page->filter('textarea#phil-spaces-setting-welcome'));
        self::assertSame(['newest' => 'Newest <u>', 'oldest_first' => 'Oldest first'], array_combine($page->filter('option')->each(static fn (Crawler $option): string => (string) $option->attr('value')), $page->filter('option')->each(static fn (Crawler $option): string => $option->text())));
        self::assertSame(['A whole number from 5 to 100.', 'At most 255 characters.', 'At most 256 characters.'], $page->filter('small')->each(static fn (Crawler $help): string => $help->text()));
        self::assertCount(0, $page->filter('[aria-invalid]'));

        foreach ($page->filter('[aria-describedby]')->each(static fn (Crawler $field): string => (string) $field->attr('aria-describedby')) as $described) {
            self::assertCount(1, $page->filter('#'.$described));
        }
    }

    public function testTheSettingsAreSaved(): void
    {
        $response = $this->submit(self::SETTINGS, 'Save', ['settings[posts_per_page]' => ' 50 ', 'settings[motto]' => ' Play ', 'settings[welcome]' => "\r\nOne\r\nTwo\rThree", 'settings[sort]' => 'oldest_first'], ['settings[open]']);
        self::assertSame([303, '/group/chess/modules?done=settings#phil-spaces-module-forum'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame(['posts_per_page' => 50, 'open' => false, 'motto' => ' Play ', 'welcome' => "\nOne\nTwo\nThree", 'sort' => 'oldest_first'], $this->world->state()->module('forum')?->settings);

        // The page sends back what it shows: nothing changes.
        self::assertStringContainsString(">\n\nOne\nTwo\nThree</textarea>", (string) $this->world->request('GET', '/group/chess/modules/forum/settings')->getContent());
        $this->submit(self::SETTINGS, 'Save');
        self::assertSame(1, $this->world->state()->version);

        $this->submit(self::SETTINGS, 'Back to the default settings');
        self::assertSame([], $this->world->state()->module('forum')?->settings);
    }

    /**
     * @param array<string, mixed> $settings
     */
    #[DataProvider('wrongSettings')]
    public function testASettingRefused(array $settings, string $field, string $message, string $shown): void
    {
        $this->world->spaces->configure($this->world->chess, 'forum', ['posts_per_page' => 30]);
        $response = $this->world->post(self::SETTINGS, ['settings' => $settings + ['open' => '1'], 'complete' => '1'], version: 0);
        $page = $this->page($response);
        $id = 'phil-spaces-setting-'.$field;

        self::assertSame([422, 'Nothing is saved yet: some settings need a correction.'], [$response->getStatusCode(), $page->filter('[role=alert]')->text()]);
        self::assertSame($message, $page->filter('#'.$id.'-error')->text());
        self::assertCount(1, $page->filter('[aria-invalid=true]'));
        self::assertSame($id.'-error', explode(' ', (string) $page->filter('#'.$id)->attr('aria-describedby'))[0]);
        self::assertSame($shown, 'textarea' === $page->filter('#'.$id)->nodeName() ? $page->filter('#'.$id)->text(normalizeWhitespace: false) : (string) $page->filter('#'.$id)->attr('value'));
        // The version first seen: a change made meanwhile is still told at the next save.
        self::assertSame('0', $page->filter('input[name=version]')->attr('value'));
        // A field that was not sent shows what the space keeps.
        self::assertSame('posts_per_page' === $field ? $shown : '30', $page->filter('#phil-spaces-setting-posts_per_page')->attr('value'));
        self::assertSame(1, $this->world->state()->version);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string, string}>
     */
    public static function wrongSettings(): iterable
    {
        $number = 'Write a whole number from 5 to 100.';

        yield 'too small' => [['posts_per_page' => '4'], 'posts_per_page', $number, '4'];
        yield 'too big' => [['posts_per_page' => '101'], 'posts_per_page', $number, '101'];
        yield 'empty' => [['posts_per_page' => ''], 'posts_per_page', $number, ''];
        yield 'with zeros' => [['posts_per_page' => '007'], 'posts_per_page', $number, '007'];
        yield 'a list' => [['posts_per_page' => ['20']], 'posts_per_page', $number, ''];
        yield 'too long' => [['motto' => str_repeat('é', 256)], 'motto', 'Shorten this text to at most 255 characters.', str_repeat('é', 256)];
        yield 'too long, on several lines' => [['welcome' => str_repeat("é\n", 129)], 'welcome', 'Shorten this text to at most 256 characters.', str_repeat("é\n", 129)];
        yield 'not a text' => [['motto' => "\xFF"], 'motto', 'Shorten this text to at most 255 characters.', "\u{FFFD}"];
        yield 'another box' => [['open' => 'maybe'], 'open', 'Tick the box or leave it empty.', '1'];
    }

    /**
     * Even in a space nobody changed yet.
     */
    #[DataProvider('posts')]
    public function testAFormThatNamesNoVersion(string $path): void
    {
        $path = str_replace('gallery/disable', 'gallery/enable', $path);
        $response = $this->world->request('POST', '/group/chess'.$path, ['_token' => World::TOKEN, 'move' => 'up', 'complete' => '1']);

        self::assertSame([409, 0], [$response->getStatusCode(), $this->world->store->saves]);
    }

    public function testEverySettingRefusedIsShown(): void
    {
        $page = $this->page($this->world->post(self::SETTINGS, ['settings' => ['posts_per_page' => 'many', 'sort' => 'none'], 'complete' => '1']));

        self::assertSame(['phil-spaces-setting-posts_per_page', 'phil-spaces-setting-sort'], $page->filter('[aria-invalid]')->each(static fn (Crawler $field): ?string => $field->attr('id')));
    }

    public function testAChoiceNotOffered(): void
    {
        $page = $this->page($response = $this->world->post(self::SETTINGS, ['settings' => ['sort' => '<none>', 'none' => 'x'], 'complete' => '1']));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('Pick one of the choices offered.', $page->filter('#phil-spaces-setting-sort-error')->text());
        self::assertSame('phil-spaces-setting-sort-error', $page->filter('select')->attr('aria-describedby'));
        self::assertCount(0, $page->filter('option[selected]'));
        self::assertCount(0, $page->filter('#phil-spaces-setting-open[checked]'));
    }

    public function testWhatWasEnteredStaysAfterAConflict(): void
    {
        $this->world->spaces->configure($this->world->chess, 'forum', ['posts_per_page' => 30, 'motto' => 'Theirs']);
        $page = $this->page($this->world->post(self::SETTINGS, ['settings' => ['posts_per_page' => '60'], 'complete' => '1'], version: 0));

        self::assertSame(['60', 'Theirs', '1'], [$page->filter('#phil-spaces-setting-posts_per_page')->attr('value'), $page->filter('#phil-spaces-setting-motto')->attr('value'), $page->filter('input[name=version]')->attr('value')]);
        self::assertCount(0, $page->filter('#phil-spaces-setting-open[checked]'));
        self::assertSame(['posts_per_page' => 30, 'motto' => 'Theirs'], $this->world->state()->module('forum')?->settings);
    }

    public function testSettingsThatNoLongerFit(): void
    {
        $this->world->store->refusal = InvalidSpace::because('Too big.');
        $response = $this->world->post(self::SETTINGS, ['settings' => ['motto' => 'Mine', 'open' => '1'], 'complete' => '1']);
        $page = $this->page($response);

        self::assertSame([422, 'This space keeps too many choices already. Shorten some texts, then try again.'], [$response->getStatusCode(), $page->filter('[role=alert]')->text()]);
        self::assertSame(['Mine', '0'], [$page->filter('#phil-spaces-setting-motto')->attr('value'), $page->filter('input[name=version]')->attr('value')]);
        self::assertSame(422, $this->world->post('/modules/forum/enable')->getStatusCode());
    }

    public function testAShortTextOfSeveralLines(): void
    {
        $this->world->spaces->configure($this->world->chess, 'forum', ['motto' => "One\nTwo"]);
        self::assertCount(1, $this->page($this->world->request('GET', '/group/chess/modules/forum/settings'))->filter('textarea#phil-spaces-setting-motto'));
    }

    public function testTheRolesOfThePermissions(): void
    {
        $page = $this->page($this->world->request('GET', '/group/chess/modules/forum/permissions'));
        self::assertSame(['Permissions of Forum <i>', 'Permissions of Forum <i> – '.Clubs::HOSTILE], [$page->filter('h1')->text(), $page->filter('title')->text()]);
        self::assertSame(['Post <u>', 'Read', 'Close topic'], $page->filter('legend')->each(static fn (Crawler $legend): string => $legend->text()));
        self::assertSame(['Organizer', 'Member', 'Visitor <b>'], $page->filter('fieldset')->first()->filter('label')->each(static fn (Crawler $label): string => $label->text()));
        self::assertSame(['phil-spaces-role-forum-post-member', 'phil-spaces-role-forum-read-member', 'phil-spaces-role-forum-read-visitor'], $page->filter('[checked]')->each(static fn (Crawler $box): ?string => $box->attr('id')));

        $response = $this->submit(self::PERMISSIONS, 'Save', ['roles[forum.post][0]' => 'organizer'], ['roles[forum.read][1]', 'roles[forum.read][2]']);
        self::assertSame([303, '/group/chess/modules?done=permissions#phil-spaces-module-forum'], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame(['forum.post' => ['organizer', 'member'], 'forum.read' => []], $this->world->state()->roles);

        $response = $this->submit(self::PERMISSIONS, 'Back to the default roles');
        self::assertSame('/group/chess/modules?done=permissions#phil-spaces-module-forum', $response->headers->get('Location'));
        self::assertSame([], $this->world->state()->roles);
    }

    public function testRolesThePageDoesNotShow(): void
    {
        $this->world->spaces->setRoles($this->world->chess, 'forum.post', ['former', 'member', 'older']);
        $this->world->post(self::PERMISSIONS, ['roles' => ['forum.post' => ['organizer', 'invented', ['member']], 'forum.read' => 'member', 'calendar.manage' => ['member']], 'complete' => '1']);

        self::assertSame(['forum.post' => ['organizer', 'former', 'older'], 'forum.read' => []], $this->world->state()->roles);
    }

    public function testTheRolesTickedStayAfterAConflict(): void
    {
        $this->world->store->meanwhile = static function (WatchedStore $store): void {
            $state = $store->find(new SpaceRef('group', 'chess'));
            $store->save(($state ?? throw new LogicException('No row.'))->withRoles('forum.read', ['visitor'])->withVersion(2), 1);
        };
        $response = $this->world->post(self::PERMISSIONS, ['roles' => ['forum.post' => ['organizer'], 'forum.read' => ['organizer']], 'complete' => '1']);
        $page = $this->page($response);

        self::assertSame([409, '2'], [$response->getStatusCode(), $page->filter('input[name=version]')->attr('value')]);
        self::assertSame(['phil-spaces-role-forum-post-organizer', 'phil-spaces-role-forum-read-organizer'], $page->filter('[checked]')->each(static fn (Crawler $box): ?string => $box->attr('id')));
        self::assertSame(['visitor'], $this->world->state()->roles['forum.read']);
    }

    /**
     * PHP drops what passes `max_input_vars` without an error: a form cut short would untick the boxes of its end.
     */
    public function testAFormCutShortChangesNothing(): void
    {
        foreach ([self::SETTINGS, self::PERMISSIONS] as $path) {
            $page = $this->page($this->world->request('GET', '/group/chess'.$path), '/group/chess'.$path);
            $fields = $page->filter('form')->form()->getPhpValues();
            self::assertSame('complete', array_key_last($fields));
            unset($fields['complete']);
            $this->refused(BadRequestHttpException::class, 'The form arrived cut short: PHP reads at most "max_input_vars" fields.', fn (): Response => $this->world->request('POST', '/group/chess'.$path, $fields));
            self::assertSame(303, $this->world->request('POST', '/group/chess'.$path, ['reset' => '1'] + $fields)->getStatusCode());
        }

        self::assertSame(0, $this->world->store->saves);
    }

    public function testMoreRolesThanTheLibraryKeeps(): void
    {
        $names = array_map(static fn (int $number): string => 'role_'.$number, range(1, 200));
        $this->world = new World(clubs: new Clubs(roles: array_combine($names, $names)));
        $response = $this->world->post(self::PERMISSIONS, ['roles' => ['forum.post' => $names], 'complete' => '1']);

        self::assertSame([422, 'This space keeps too many choices already. Shorten some texts, then try again.'], [$response->getStatusCode(), $this->page($response)->filter('[role=alert]')->text()]);
    }

    public function testTheTabsMoveFromThePage(): void
    {
        foreach (['forum', 'gallery', 'wiki'] as $module) {
            $this->world->spaces->enable($this->world->chess, $module);
        }

        $page = $this->page($this->world->request('GET', '/group/chess/modules'));
        self::assertSame(['Move Forum <i> down', 'Move Gallery up', 'Move Gallery down', 'Move Wiki up'], \array_slice($this->buttons($page), 4));
        $response = $this->submit('/modules', 'Move Wiki up');
        self::assertSame([303, '/group/chess/modules?done=tabs#phil-spaces-tab-wiki'], [$response->getStatusCode(), $response->headers->get('Location')]);
        $this->submit('/modules', 'Move Forum <i> down');
        self::assertSame(['wiki', 'calendar', 'forum', 'gallery'], $this->world->state()->tabOrder);

        $page = $this->page($this->world->request('GET', '/group/chess/modules'));
        self::assertSame(['phil-spaces-tab-wiki', 'phil-spaces-tab-forum', 'phil-spaces-tab-gallery'], $page->filter('ol > li')->each(static fn (Crawler $tab): ?string => $tab->attr('id')));
        $response = $this->submit('/modules', 'Back to the usual order');
        self::assertSame('/group/chess/modules?done=tabs#phil-spaces-tabs', $response->headers->get('Location'));
        self::assertSame([], $this->world->state()->tabOrder);
        $this->refused(BadRequestHttpException::class, 'A tab moves "up" or "down".', fn (): Response => $this->world->post('/tabs/wiki/move', ['move' => 'left']));
    }

    public function testOneTabHasNoOrder(): void
    {
        $this->world->spaces->enable($this->world->chess, 'gallery');
        self::assertCount(0, $this->page($this->world->request('GET', '/group/chess/modules'))->filter('#phil-spaces-tabs'));
    }

    #[DataProvider('outcomes')]
    public function testOnlyTheOutcomesOfThePagesAreTold(string $done, ?string $message): void
    {
        $status = $this->page($this->world->request('GET', '/group/chess/modules?done='.$done))->filter('[role=status]');
        self::assertSame($message, 0 === $status->count() ? null : $status->text());
    }

    /**
     * @return iterable<array{string, string|null}>
     */
    public static function outcomes(): iterable
    {
        yield ['enabled', 'The module is on.'];
        yield ['disabled', 'The module is off.'];
        yield ['settings', 'The settings are saved.'];
        yield ['permissions', 'The permissions are saved.'];
        yield ['tabs', 'The order of the tabs is saved.'];
        yield ['your+account+is+closed', null];
        yield ['', null];
    }

    public function testThePagesInFrenchOnTheLayoutOfTheApplication(): void
    {
        $this->world = new World(layout: 'app.html.twig', locale: 'fr');
        $content = (string) $this->world->request('GET', '/group/chess/modules')->getContent();

        self::assertStringStartsWith('APP Modules de Chess', $content);
        self::assertStringContainsString('À activer d&#039;abord : Forum &lt;i&gt;.', $content);
    }

    public function testBothCatalogsSayTheSame(): void
    {
        $keys = static function (string $locale): array {
            $catalog = require \dirname(__DIR__, 3).'/translations/phil_spaces.'.$locale.'.php';
            self::assertIsArray($catalog);

            return array_map(static fn (mixed $text): int => \is_string($text) ? substr_count($text, '%') : -1, $catalog);
        };

        self::assertSame($keys('en'), $keys('fr'));
    }

    /**
     * What a browser sends when it presses the button of the page.
     *
     * @param array<string, string> $values
     * @param list<string>          $unticked
     */
    private function submit(string $path, string $button, array $values = [], array $unticked = []): Response
    {
        $address = '/group/chess'.$path;
        $form = $this->page($this->world->request('GET', $address), $address)->selectButton($button)->form();

        foreach ($unticked as $name) {
            $form->remove($name);
        }

        $form->setValues($values);

        return $this->world->request('POST', (string) parse_url($form->getUri(), \PHP_URL_PATH), $form->getPhpValues());
    }

    /**
     * @param class-string<HttpExceptionInterface> $exception
     * @param Closure(): Response                  $request
     */
    private function refused(string $exception, string $message, Closure $request): void
    {
        try {
            $request();
        } catch (HttpExceptionInterface $httpException) {
            self::assertSame([$exception, $message], [$httpException::class, $httpException->getMessage()]);

            return;
        }

        self::fail('The request was not refused.');
    }

    private function page(Response $response, string $path = '/'): Crawler
    {
        return new Crawler((string) $response->getContent(), 'http://localhost'.$path);
    }

    /**
     * @return list<string>
     */
    private function buttons(Crawler $page): array
    {
        return $page->filter('button')->each(static fn (Crawler $button): string => $button->text());
    }

    /**
     * @return list<string>
     */
    private function states(Crawler $page): array
    {
        return $page->filter('ul > li > p:first-of-type')->each(static fn (Crawler $state): string => $state->text());
    }
}
