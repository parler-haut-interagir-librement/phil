<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Fixture;

use DateInterval;
use Phil\ShareLinks\InMemoryDailySalts;
use Phil\ShareLinks\InMemoryShareLinkStore;
use Phil\ShareLinks\InMemoryVisitStore;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\TokenHasher;
use Phil\ShareLinksBundle\Infrastructure\Http\ManageController;
use Phil\ShareLinksBundle\Infrastructure\Http\Pages;
use Phil\ShareLinksBundle\Infrastructure\Http\PasswordCookie;
use Phil\ShareLinksBundle\Infrastructure\Http\ShareController;
use Phil\ShareLinksBundle\Infrastructure\Http\SubscriptionController;
use Phil\ShareLinksBundle\Infrastructure\Subscription\InMemorySubscriptionStore;
use Phil\ShareLinksBundle\Infrastructure\Subscription\LinkOrigin;
use Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionMailer;
use Phil\ShareLinksBundle\Infrastructure\Subscription\Subscriptions;
use Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionSeal;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Translation\Loader\PhpFileLoader as CatalogLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The bundle's pages on real Twig, routing and translation, with the routes of `config/routes.php` under `/s` and of
 * `config/routes/manage.php` under `/admin/share-links` on `https://docs.example`, the stores in memory, a handbook
 * holding a chapter, and a password limiter of two tries.
 */
final readonly class Web
{
    public const string PACKAGE = __DIR__.'/../../..';

    public const string SECRET = 'a secret of at least thirty-two bytes';

    public MockClock $clock;

    public InMemoryShareLinkStore $store;

    public TokenHasher $tokens;

    public SwitchablePolicy $policy;

    public ShareLinks $links;

    public UrlGenerator $urls;

    public Environment $twig;

    public Pages $pages;

    public RecordingPages $shared;

    public PasswordCookie $cookie;

    public OwnerVoter $voter;

    public TokenStorage $session;

    public InMemorySubscriptionStore $subscriptionStore;

    public RecordingMailer $mailer;

    public Subscriptions $subscriptions;

    public function __construct(?LinkOrigin $origin = null)
    {
        $this->clock = new MockClock('2026-12-16 10:00:00', 'UTC');
        $this->store = new InMemoryShareLinkStore();
        $this->tokens = new TokenHasher(self::SECRET);
        $this->policy = new SwitchablePolicy();
        $this->links = new ShareLinks($this->store, new InMemoryVisitStore(), new InMemoryDailySalts(), $this->tokens, new Tree(), $this->policy, null, new DateInterval('P30D'), ['cost' => 4]);

        $routes = new RouteCollection();
        $visitor = new PhpFileLoader(new FileLocator(self::PACKAGE.'/config'))->load('routes.php');
        $visitor->addPrefix('/s');

        $manage = new PhpFileLoader(new FileLocator(self::PACKAGE.'/config/routes'))->load('manage.php');
        $manage->addPrefix('/admin/share-links');

        $subscriptions = new PhpFileLoader(new FileLocator(self::PACKAGE.'/config/routes'))->load('subscriptions.php');
        $subscriptions->addPrefix('/s');

        $routes->addCollection($subscriptions);
        $routes->addCollection($visitor);
        $routes->addCollection($manage);

        $this->urls = new UrlGenerator($routes, new RequestContext(host: 'docs.example', scheme: 'https'));

        $translator = new Translator('en');
        $translator->addLoader('php', new CatalogLoader());
        foreach (['en', 'fr'] as $locale) {
            $translator->addResource('php', self::PACKAGE.'/translations/phil_share_links.'.$locale.'.php', $locale, 'phil_share_links');
        }

        $loader = new FilesystemLoader();
        $loader->addPath(self::PACKAGE.'/templates', 'PhilShareLinks');

        $this->twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'name']);
        $this->twig->addExtension(new TranslationExtension($translator));
        $this->twig->addExtension(new RoutingExtension($this->urls));

        $this->pages = new Pages($this->twig);
        $this->shared = new RecordingPages();
        $this->cookie = new PasswordCookie(self::SECRET);
        $this->voter = new OwnerVoter();
        $this->session = new TokenStorage();
        $this->session->setToken(new UsernamePasswordToken(new InMemoryUser('owner', null), 'main'));

        $this->subscriptionStore = new InMemorySubscriptionStore();
        $this->mailer = new RecordingMailer();
        $this->subscriptions = new Subscriptions(
            $this->subscriptionStore,
            $this->store,
            $this->tokens,
            new Tree(),
            $this->policy,
            new SubscriptionSeal(self::SECRET),
            new SubscriptionMailer($this->mailer, $this->twig, $this->urls, 'pages@docs.example', $origin ?? new LinkOrigin()),
            $this->clock,
        );
    }

    public function subscription(): SubscriptionController
    {
        $limiter = new RateLimiterFactory(['id' => 'subscription', 'policy' => 'sliding_window', 'limit' => 2, 'interval' => '1 hour'], new InMemoryStorage());

        return new SubscriptionController($this->subscriptions, $this->links, $this->store, $this->tokens, $this->pages, $this->cookie, $limiter, $this->urls, $this->clock, new FixedTokens());
    }

    public function share(): ShareController
    {
        $limiter = new RateLimiterFactory(['id' => 'password', 'policy' => 'sliding_window', 'limit' => 2, 'interval' => '15 minutes'], new InMemoryStorage());

        return new ShareController($this->links, $this->store, $this->tokens, $this->shared, $this->pages, $this->cookie, $limiter, $this->urls, $this->clock, new FixedTokens());
    }

    public function manage(): ManageController
    {
        return new ManageController($this->links, $this->voter, $this->session, new FixedTokens(), $this->pages, $this->urls, $this->clock);
    }

    public static function handbook(): SharedResource
    {
        return new SharedResource('document', 'handbook');
    }
}
