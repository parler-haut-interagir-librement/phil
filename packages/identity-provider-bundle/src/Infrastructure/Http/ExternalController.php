<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Http;

use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\ExternalIdentities;
use Phil\IdentityProviderBundle\Infrastructure\Federation\Contract\ExternalProvider;
use Phil\IdentityProviderBundle\Infrastructure\Federation\ExternalProviders;
use Phil\IdentityProviderBundle\Infrastructure\Federation\ExternalStart;
use Phil\IdentityProviderBundle\Infrastructure\Federation\LinkIntents;
use Phil\IdentityProviderBundle\Infrastructure\Security\ExternalAuthenticator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The federated providers: the start of a sign-in with one of them, the page of the identities linked to the account,
 * the link of a new one — confirmed on its own page by a form, after a recent proof — and the removal of one — never the
 * last way to sign in.
 */
final readonly class ExternalController
{
    public const string PAGE = 'phil_identity_provider_external';

    public const string LINK = 'phil_identity_provider_external_link';

    public const string CONFIRM = 'phil_identity_provider_external_link_confirm';

    public function __construct(
        private Pages $pages,
        private ExternalProviders $providers,
        private ExternalIdentities $identities,
        private UrlGeneratorInterface $urls,
        private LinkIntents $intents,
    ) {
    }

    public function start(Request $request, string $provider): Response
    {
        return Pages::noStore($this->started($request, $this->provider($provider))->response);
    }

    /**
     * Asks to confirm the link of an identity of the provider. The recent proof is asked for here already: a new proof
     * comes back to a page read by GET, and to the application's default page after a form.
     */
    public function confirm(string $provider): Response
    {
        $this->pages->requireStepUp();

        return $this->pages->render('external/link', ['provider' => $this->provider($provider)]);
    }

    /**
     * Starts the link of an identity of the provider to the signed-in account: its callback links only what this form
     * asked for, by the answer to this start.
     */
    public function link(Request $request, string $provider): Response
    {
        $account = $this->pages->requireStepUp();
        $this->pages->checkCsrf($request);
        $external = $this->provider($provider);
        $start = $this->started($request, $external);
        $this->intents->remember($request, $account, $external->name(), $start->state);

        return Pages::noStore($start->response);
    }

    public function page(): Response
    {
        $account = $this->pages->requireAccount();

        return $this->pages->render('external/identities', ['identities' => $this->identities->of($account), 'providers' => $this->providers->all(), 'errors' => []]);
    }

    public function unlink(Request $request, string $id): Response
    {
        $account = $this->pages->requireStepUp();
        $this->pages->checkCsrf($request);

        try {
            $this->identities->unlink($account, $id);
        } catch (Refused $refused) {
            return $this->pages->render('external/identities', ['identities' => $this->identities->of($account), 'providers' => $this->providers->all(), 'errors' => $refused->reasons], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->pages->redirect(self::PAGE);
    }

    private function provider(string $name): ExternalProvider
    {
        return $this->providers->get($name) ?? throw new NotFoundHttpException('No such provider.');
    }

    private function started(Request $request, ExternalProvider $provider): ExternalStart
    {
        return $provider->start($request, $this->urls->generate(ExternalAuthenticator::ROUTE, ['provider' => $provider->name()], UrlGeneratorInterface::ABSOLUTE_URL));
    }
}
