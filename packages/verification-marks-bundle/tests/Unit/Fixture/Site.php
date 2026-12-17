<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Fixture;

use Override;
use Phil\VerificationMarks\InMemoryVerificationMarksStore;
use Phil\VerificationMarks\NamedVerifiers;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarksBundle\Application\Contract\OrganizationNamesInterface;
use Phil\VerificationMarksBundle\Application\Contract\ProfileAddressesInterface;
use Phil\VerificationMarksBundle\Infrastructure\Http\Access;
use Phil\VerificationMarksBundle\Infrastructure\Http\MarksController;
use Phil\VerificationMarksBundle\Infrastructure\Http\MarksGuard;
use Phil\VerificationMarksBundle\Infrastructure\Http\Pages;
use Phil\VerificationMarksBundle\Infrastructure\Http\VerifierController;
use Phil\VerificationMarksBundle\Infrastructure\Proof\ProofChecks;
use Phil\VerificationMarksBundle\Infrastructure\Proof\SafeProofReader;
use Phil\VerificationMarksBundle\Infrastructure\Security\TokenMemberDirectory;
use Phil\VerificationMarksBundle\Infrastructure\Twig\VerificationMarksExtension;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader as RoutesLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Core\Authentication\AuthenticationMethod;
use Symfony\Component\Security\Core\Authentication\AuthenticationTrustResolver;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationChecker;
use Symfony\Component\Security\Core\Authorization\Voter\AuthenticatedVoter;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Translation\Loader\PhpFileLoader as CatalogLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The bundle's pages as an application serves them, without a kernel: the real templates, routes and catalogs, the
 * library on an in-memory store, `verifier-1` the one verifier, `spokesperson-1` the one who speaks for
 * `organization:o1` and `spokesperson-2` for `organization:o2`, the web and the DNS of the test, and profiles at
 * `https://example.com/{@id}`. When organizations are named, `organization:o1` is `Org One` and the other has no name.
 * A member signs in by password at the clock's time, recent for two hours. A racing site loses every new mark to another
 * request.
 */
final readonly class Site
{
    public const string PROFILE = 'https://example.com/@';

    public MockClock $clock;

    public InMemoryVerificationMarksStore $store;

    public VerificationMarks $marks;

    public Sites $web;

    public StaticTxt $dns;

    public ProofChecks $checks;

    public MarksController $controller;

    public VerifierController $verifier;

    public MarksGuard $guard;

    public Environment $twig;

    private TokenStorage $tokens;

    public function __construct(string $locale = 'en', bool $profiles = true, bool $racing = false, bool $names = false)
    {
        $root = \dirname(__DIR__, 3);
        $this->clock = new MockClock('2026-06-01 10:00:00 UTC');
        $this->store = new InMemoryVerificationMarksStore();
        $this->marks = new VerificationMarks($racing ? new RacingStore($this->store) : $this->store, $this->clock, null, new NamedVerifiers(['verifier-1'], ['organization:o1' => ['spokesperson-1'], 'organization:o2' => ['spokesperson-2']]));
        $this->web = new Sites();
        $this->dns = new StaticTxt();
        $this->checks = new ProofChecks($this->marks, $this->store, new SafeProofReader($this->web->client()), $this->dns, $this->clock);
        $this->tokens = new TokenStorage();
        $access = new Access(new TokenMemberDirectory($this->tokens));
        $this->guard = new MarksGuard(new CsrfTokenManager(storage: new MemoryCsrfTokenStorage()));

        $urls = new UrlGenerator(new RoutesLoader(new FileLocator($root.'/config'))->load('routes.php'), new RequestContext('/verification'));
        $translator = new Translator($locale);
        $translator->addLoader('php', new CatalogLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_verification_marks.'.$language.'.php', $language, 'phil_verification_marks');
        }

        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilVerificationMarks');

        $this->twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'html']);
        $this->twig->addExtension(new TranslationExtension($translator));
        $this->twig->addExtension(new RoutingExtension($urls));

        $extension = new VerificationMarksExtension($this->marks, $names ? new class implements OrganizationNamesInterface {
            #[Override]
            public function nameOf(SubjectRef $organization): ?string
            {
                return 'organization:o1' === $organization->key() ? 'Org One' : null;
            }
        } : null);
        $this->twig->addExtension(new AttributeExtension(VerificationMarksExtension::class));
        $this->twig->addRuntimeLoader(new FactoryRuntimeLoader([VerificationMarksExtension::class => static fn (): VerificationMarksExtension => $extension]));

        $pages = new Pages($this->twig);
        $addresses = $profiles ? new class implements ProfileAddressesInterface {
            #[Override]
            public function of(SubjectRef $subject): string
            {
                return Site::PROFILE.$subject->id;
            }
        } : null;

        $this->controller = new MarksController($this->marks, $this->checks, $addresses, $access, $this->guard, $pages, $urls);
        $authorization = new AuthorizationChecker($this->tokens, new AccessDecisionManager([new AuthenticatedVoter(new AuthenticationTrustResolver(clock: $this->clock))]));
        $this->verifier = new VerifierController($this->marks, $access, $this->guard, $pages, $urls, $authorization);
    }

    /**
     * @param int $ago how many seconds before the clock's time the member gave the password
     */
    public function signIn(?string $member, int $ago = 0): void
    {
        $token = null === $member ? null : new UsernamePasswordToken(new InMemoryUser($member, null), 'main');
        $token?->setAuthenticationProofs([AuthenticationMethod::PASSWORD => $this->clock->now()->getTimestamp() - $ago]);
        $this->tokens->setToken($token);
    }

    public static function member(string $id): SubjectRef
    {
        return new SubjectRef('member', $id);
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

    /**
     * A page that links back to the member's profile with `rel="me"`.
     */
    public static function linkingBack(string $member): string
    {
        return '<!DOCTYPE html><html><head><title>Site</title></head><body><a rel="me" href="'.self::PROFILE.$member.'">Me</a></body></html>';
    }
}
