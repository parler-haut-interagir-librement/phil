<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Fixture;

use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\NamedAdministrators;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Access;
use Phil\OwnershipTransferBundle\Infrastructure\Http\OfferController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Pages;
use Phil\OwnershipTransferBundle\Infrastructure\Http\ResourceController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\TransferGuard;
use Phil\OwnershipTransferBundle\Infrastructure\Security\TokenMemberDirectory;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader as RoutesLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Translation\Loader\PhpFileLoader as CatalogLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The bundle's pages as an application serves them, without a kernel: the real templates, routes and catalogs, the
 * library on an in-memory store and registry, `admin-1` the one administrator, and a sign-in the test makes recent or
 * stale.
 */
final readonly class Site
{
    public MockClock $clock;

    public InMemoryOwnerRegistry $owners;

    public OwnershipTransfers $transfers;

    public RecentSignIn $security;

    public OfferController $offers;

    public ResourceController $resources;

    public TransferGuard $guard;

    private TokenStorage $tokens;

    public function __construct(string $locale = 'en')
    {
        $root = \dirname(__DIR__, 3);
        $this->clock = new MockClock('2026-06-01 10:00:00 UTC');
        $this->owners = new InMemoryOwnerRegistry();
        $policy = new NamedAdministrators(['admin-1']);
        $this->transfers = new OwnershipTransfers(new InMemoryOwnershipTransferStore(), $this->owners, $this->clock, null, $policy);
        $this->tokens = new TokenStorage();
        $this->security = new RecentSignIn([AuthenticatedVoter::IS_AUTHENTICATED_RECENTLY]);
        $members = new TokenMemberDirectory($this->tokens);
        $access = new Access($this->security, $members);
        $this->guard = new TransferGuard(new CsrfTokenManager(storage: new MemoryCsrfTokenStorage()));

        $urls = new UrlGenerator(new RoutesLoader(new FileLocator($root.'/config'))->load('routes.php'), new RequestContext('/transfers'));
        $translator = new Translator($locale);
        $translator->addLoader('php', new CatalogLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_ownership_transfer.'.$language.'.php', $language, 'phil_ownership_transfer');
        }

        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilOwnershipTransfer');

        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'html']);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new RoutingExtension($urls));

        $pages = new Pages($twig);

        $this->offers = new OfferController($this->transfers, $access, $this->guard, $pages, $urls);
        $this->resources = new ResourceController($this->transfers, $this->owners, $policy, $members, $access, $this->guard, $pages, $urls, ['editor', 'viewer']);
    }

    public function signIn(?string $member): void
    {
        $this->tokens->setToken(null === $member ? null : new UsernamePasswordToken(new InMemoryUser($member, null), 'main'));
    }

    public function own(string $type, string $id, string $member): ResourceRef
    {
        $resource = new ResourceRef($type, $id);
        $this->owners->own($resource, $member);

        return $resource;
    }

    /**
     * A form post with the bundle's token, unless another is given.
     *
     * @param array<string, string> $fields
     */
    public function post(array $fields = [], ?string $token = null): Request
    {
        return Request::create('/', 'POST', ['_token' => $token ?? $this->guard->token(), ...$fields]);
    }
}
