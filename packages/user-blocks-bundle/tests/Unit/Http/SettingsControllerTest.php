<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Http;

use DateTimeImmutable;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocksBundle\Application\InstanceAwareUserBlocksStore;
use Phil\UserBlocksBundle\Application\InstanceBlocks;
use Phil\UserBlocksBundle\Infrastructure\Http\Exception\FilterRefused;
use Phil\UserBlocksBundle\Infrastructure\Http\FilterForm;
use Phil\UserBlocksBundle\Infrastructure\Http\SettingsController;
use Phil\UserBlocksBundle\Infrastructure\Memory\InMemoryInstanceBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Security\CurrentMember;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[CoversClass(SettingsController::class)]
#[CoversClass(FilterForm::class)]
#[CoversClass(FilterRefused::class)]
final class SettingsControllerTest extends TestCase
{
    private const string TOKEN = 'valid-token';

    private InMemoryUserBlocksStore $members;

    private UserBlocks $blocks;

    private InstanceBlocks $instance;

    private TokenStorage $tokens;

    protected function setUp(): void
    {
        $clock = new MockClock('2026-12-21 10:00:00');
        $this->members = new InMemoryUserBlocksStore();
        $lifts = new InMemoryInstanceBlocksStore();
        $this->instance = new InstanceBlocks($lifts, $clock);
        $this->blocks = new UserBlocks(new InstanceAwareUserBlocksStore($this->members, $lifts), $clock);
        $this->tokens = new TokenStorage();
        $this->tokens->setToken(new UsernamePasswordToken(new InMemoryUser('member-1', null), 'main'));
    }

    public function testThePageListsTheMeasuresTheFiltersAndThoseOfTheInstance(): void
    {
        $this->blocks->mute('member-1', 'member-2', new DateTimeImmutable('2026-12-31 08:00:00'));
        $this->members->save(new Restriction('member-1', Target::member('member-3'), RestrictionLevel::Ignore, new DateTimeImmutable('2026-11-01'), new DateTimeImmutable('2026-12-01')));
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Ignore);
        $this->instance->take(Target::group('trolls'), RestrictionLevel::Mute);
        $this->instance->liftFor('member-1', Target::group('trolls'));

        $response = $this->controller()(Request::create('/settings/blocks'));
        $page = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertStringContainsString('<title>Blocages et filtres</title>', $page);
        self::assertStringContainsString('En sourdine · membre <bdi>member-2</bdi> · jusqu’au 2026-12-31 08:00', $page);
        self::assertStringNotContainsString('member-3', $page);
        self::assertStringContainsString('Ignoré · domaine <bdi>spam.example</bdi>', $page);
        self::assertStringContainsString('value="lift_instance"', $page);
        self::assertStringContainsString('En sourdine · groupe <bdi>trolls</bdi> · levée pour vous', $page);
        self::assertStringContainsString('value="restore_instance"', $page);
        self::assertStringContainsString('Vous n’avez aucun filtre de mots.', $page);
        self::assertStringContainsString('name="_token" value="'.self::TOKEN.'"', $page);
        self::assertStringContainsString('action="/settings/blocks/"', $page);
    }

    public function testAnEmptyPageInEnglish(): void
    {
        $page = (string) $this->controller(locale: 'en', instance: false)(Request::create('/settings/blocks'))->getContent();

        self::assertStringContainsString('You restrict no one.', $page);
        self::assertStringContainsString('You have no keyword filter.', $page);
        self::assertStringNotContainsString('Restrictions of this site', $page);
    }

    public function testWithoutTheMeasuresOfTheInstanceTheirFormsChangeNothing(): void
    {
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Ignore);
        $controller = $this->controller(instance: false);

        foreach (['lift_instance', 'restore_instance'] as $action) {
            self::assertSame(Response::HTTP_SEE_OTHER, $controller($this->post(['action' => $action, 'kind' => 'domain', 'target' => 'spam.example']))->getStatusCode());
        }

        self::assertFalse($this->instance->isLiftedBy('member-1', Target::domain('spam.example')));
    }

    public function testAMemberLiftsTheirMeasure(): void
    {
        $this->blocks->mute('member-1', 'member-2');

        $response = $this->controller()($this->post(['action' => 'lift', 'kind' => 'member', 'target' => 'member-2']));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/settings/blocks/', $response->getTargetUrl());
        self::assertSame([], $this->members->restrictionsOf('member-1'));
    }

    public function testAMemberLiftsAMeasureOfTheInstanceForThemselvesThenTakesItBack(): void
    {
        $this->instance->take(Target::domain('spam.example'), RestrictionLevel::Ignore);

        $this->controller()($this->post(['action' => 'lift_instance', 'kind' => 'domain', 'target' => 'spam.example']));
        self::assertTrue($this->instance->isLiftedBy('member-1', Target::domain('spam.example')));
        self::assertFalse($this->instance->isLiftedBy('member-2', Target::domain('spam.example')));

        $this->controller()($this->post(['action' => 'restore_instance', 'kind' => 'domain', 'target' => 'spam.example']));
        self::assertFalse($this->instance->isLiftedBy('member-1', Target::domain('spam.example')));
    }

    public function testAMemberAddsThenRemovesAFilter(): void
    {
        $response = $this->controller()($this->post([
            'action' => 'add_filter',
            'title' => 'Spoilers',
            'keywords' => "ending\n\n  twist  \r\n   \n",
            'contexts' => ['mystery', 'feed', 'discussion'],
            'filter_action' => 'hide',
            'days' => '2',
        ]));

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        $filters = $this->blocks->filtersOf('member-1');
        self::assertCount(1, $filters);
        self::assertSame(['title' => 'Spoilers', 'keywords' => [['keyword' => 'ending', 'whole_word' => true], ['keyword' => 'twist', 'whole_word' => true]], 'contexts' => ['feed', 'discussion'], 'action' => 'hide', 'expires_in' => 172_800], $filters[0]->definition->toArray());

        $page = (string) $this->controller()(Request::create('/settings/blocks'))->getContent();
        self::assertStringContainsString('Spoilers · Masquer', $page);

        $this->controller()($this->post(['action' => 'remove_filter', 'filter' => $filters[0]->id]));
        self::assertSame([], $this->blocks->filtersOf('member-1'));
    }

    public function testAFilterWithoutActionWarnsForGood(): void
    {
        $this->controller()($this->post(['action' => 'add_filter', 'title' => 'Spoilers', 'keywords' => 'ending', 'contexts' => ['feed'], 'filter_action' => 'shout']));

        self::assertSame(['title' => 'Spoilers', 'keywords' => [['keyword' => 'ending', 'whole_word' => true]], 'contexts' => ['feed'], 'action' => 'warn', 'expires_in' => null], $this->blocks->filtersOf('member-1')[0]->definition->toArray());
    }

    public function testARefusedFilterIsShownWithWhatWasSent(): void
    {
        $response = $this->controller()($this->post(['action' => 'add_filter', 'title' => 'Spoilers', 'keywords' => "\n", 'contexts' => ['feed']]));
        $page = (string) $response->getContent();

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('role="alert"', $page);
        self::assertStringContainsString('value="Spoilers"', $page);
        self::assertSame([], $this->blocks->filtersOf('member-1'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedFilters(): iterable
    {
        yield 'no title' => [['title' => ' '], 'Le titre compte de 1 à 100 caractères, sans caractère de contrôle.'];
        yield 'a title too long' => [['title' => str_repeat('a', 101)], 'Le titre compte de 1 à 100 caractères, sans caractère de contrôle.'];
        yield 'no keyword' => [['keywords' => " \n "], 'Écrivez de 1 à 30 mots, un par ligne.'];
        yield 'too many keywords' => [['keywords' => implode("\n", range(1, 31))], 'Écrivez de 1 à 30 mots, un par ligne.'];
        yield 'a keyword too long' => [['keywords' => "fin\n".str_repeat('é', 65)], '« '.str_repeat('é', 65).' » est trop long ou contient un caractère invisible : un mot compte 64 caractères au plus.'];
        yield 'a keyword twice' => [['keywords' => "fin\nÉté\nété"], '« été » est écrit deux fois.'];
        yield 'no context' => [['contexts' => []], 'Choisissez au moins un endroit où le filtre s’applique.'];
        yield 'an unknown context' => [['contexts' => ['mystery', ['feed']]], 'Choisissez au moins un endroit où le filtre s’applique.'];
        yield 'a duration that is no number' => [['days' => 'demain'], 'La durée est un nombre de jours, de 0 à 3650.'];
        yield 'a duration too long' => [['days' => '3651'], 'La durée est un nombre de jours, de 0 à 3650.'];
        yield 'a duration that overflows' => [['days' => '99999999999999999999'], 'La durée est un nombre de jours, de 0 à 3650.'];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('refusedFilters')]
    public function testARefusedFilterIsExplainedInTheLanguageOfThePage(array $fields, string $message): void
    {
        $response = $this->controller()($this->post($fields + ['action' => 'add_filter', 'title' => 'Fins', 'keywords' => 'fin', 'contexts' => ['feed'], 'days' => '']));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('<p class="phil-user-blocks__error" role="alert">'.$message.'</p>', (string) $response->getContent());
        self::assertSame([], $this->blocks->filtersOf('member-1'));
    }

    public function testTheLongestFilterIsTaken(): void
    {
        $this->controller()($this->post(['action' => 'add_filter', 'title' => str_repeat('a', 100), 'keywords' => implode("\n", range(1, 30)), 'contexts' => ['feed'], 'days' => ' 3650 ']));

        self::assertSame(315_360_000, $this->blocks->filtersOf('member-1')[0]->definition->expiresIn);
        self::assertCount(30, $this->blocks->filtersOf('member-1')[0]->definition->keywords);
    }

    public function testTheOtherRefusalsAreExplainedToo(): void
    {
        $page = (string) $this->controller()($this->post(['action' => 'lift', 'kind' => 'domain', 'target' => 'not a domain']))->getContent();
        self::assertStringContainsString('role="alert">Ce changement est refusé.</p>', $page);

        for ($number = 0; $number < UserBlocks::MAX_FILTERS; ++$number) {
            $this->blocks->addFilter('member-1', new FilterDefinition('Fins', [new Keyword('fin')], [Context::Feed]));
        }

        $page = (string) $this->controller()($this->post(['action' => 'add_filter', 'title' => 'Fins', 'keywords' => 'fin', 'contexts' => ['feed']]))->getContent();
        self::assertStringContainsString('role="alert">Vous avez déjà 50 filtres, le plus permis : retirez-en un d’abord.</p>', $page);
    }

    public function testNobodySignedInIsDenied(): void
    {
        $this->tokens->setToken(null);

        $this->expectException(AccessDeniedException::class);

        $this->controller()(Request::create('/settings/blocks'));
    }

    public function testAFormWithoutAValidTokenIsRefused(): void
    {
        $this->blocks->mute('member-1', 'member-2');

        try {
            $this->controller()($this->post(['action' => 'lift', 'kind' => 'member', 'target' => 'member-2'], 'stale'));
            self::fail('A stale form was taken.');
        } catch (BadRequestHttpException $badRequestHttpException) {
            self::assertSame('The form expired: load the page again.', $badRequestHttpException->getMessage());
        }

        $request = $this->post(['action' => 'lift', 'kind' => 'member', 'target' => 'member-2']);
        $request->headers->set('Sec-Fetch-Site', 'cross-site');

        try {
            $this->controller()($request);
            self::fail('A form from another site was taken.');
        } catch (BadRequestHttpException) {
            self::assertCount(1, $this->members->restrictionsOf('member-1'));
        }

        $request = $this->post(['action' => 'lift', 'kind' => 'member', 'target' => 'member-2']);
        $request->headers->set('Sec-Fetch-Site', 'same-origin');
        $this->controller()($request);
        self::assertSame([], $this->members->restrictionsOf('member-1'));
    }

    public function testAnUnknownChangeOrKindIsRefused(): void
    {
        foreach ([['action' => 'shout'], ['action' => 'lift', 'kind' => 'planet', 'target' => 'mars']] as $fields) {
            try {
                $this->controller()($this->post($fields));
                self::fail('An unknown change was taken.');
            } catch (BadRequestHttpException $refused) {
                self::assertContains($refused->getMessage(), ['No such change.', 'No such kind of target.']);
            }
        }
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function post(array $fields, string $token = self::TOKEN): Request
    {
        return Request::create('/settings/blocks', 'POST', ['_token' => $token] + $fields);
    }

    private function controller(string $locale = 'fr', bool $instance = true): SettingsController
    {
        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', \dirname(__DIR__, 3).'/translations/phil_user_blocks.'.$language.'.php', $language, 'phil_user_blocks');
        }

        $routes = new RouteCollection();
        $routes->add(SettingsController::ROUTE, new Route('/settings/blocks/'));

        $urls = new UrlGenerator($routes, new RequestContext());
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 3).'/templates', 'PhilUserBlocks');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new RoutingExtension($urls));
        $twig->addGlobal('app', ['request' => ['locale' => $locale]]);

        return new SettingsController($this->blocks, $this->members, new MockClock('2026-12-21 10:00:00'), new CurrentMember($this->tokens), $this->csrf(), $twig, $urls, '@PhilUserBlocks/layout.html.twig', $instance ? $this->instance : null);
    }

    private function csrf(): CsrfTokenManagerInterface
    {
        return new readonly class(self::TOKEN) implements CsrfTokenManagerInterface {
            public function __construct(private string $value)
            {
            }

            public function getToken(string $tokenId): CsrfToken
            {
                return new CsrfToken($tokenId, SettingsController::TOKEN_ID === $tokenId ? $this->value : 'other');
            }

            public function refreshToken(string $tokenId): CsrfToken
            {
                return $this->getToken($tokenId);
            }

            public function removeToken(string $tokenId): ?string
            {
                return null;
            }

            public function isTokenValid(CsrfToken $token): bool
            {
                return SettingsController::TOKEN_ID === $token->getId() && $this->value === $token->getValue();
            }
        };
    }
}
