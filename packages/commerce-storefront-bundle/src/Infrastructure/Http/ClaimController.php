<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use Phil\CommerceStorefrontBundle\Application\GuestClaims;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The page a claim link opens: it shows which order the link names and, to a signed-in customer, the form that
 * attaches it to their account. Opening it changes nothing; the form does, with the CSRF token.
 */
final readonly class ClaimController
{
    public const string SHOW = 'phil_commerce_storefront_claim';

    public function __construct(
        private StorefrontGuard $guard,
        private StorefrontContext $context,
        private Pages $pages,
        private TranslatorInterface $translator,
        private ?GuestClaims $claims = null,
        private ?string $loginRoute = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        // The token comes in the query string of the link, then in the form, as phil/access-links writes it.
        $token = $request->isMethod('POST') ? $request->request->getString('token') : $request->query->getString('token');

        if (!$this->claims instanceof GuestClaims) {
            throw new NotFoundHttpException('The link opens nothing.');
        }

        $customer = $this->context->customer();

        if ($request->isMethod('POST')) {
            if (!$this->guard->isTrustedRequest($request) || null === $customer) {
                return $this->pages->refused($this->translator->trans('storefront.refused.stale', [], 'phil_commerce_storefront'), CatalogueController::LIST);
            }

            $claimed = $this->claims->claim($token, $customer);

            return null === $claimed ? throw new NotFoundHttpException('The link opens nothing.') : $this->pages->redirect(AccountController::ORDER, ['number' => $claimed]);
        }

        $number = $this->claims->orderOf($token) ?? throw new NotFoundHttpException('The link opens nothing.');
        $response = $this->pages->render('claim/show.html.twig', [
            'number' => $number,
            'token' => $token,
            'signed_in' => null !== $customer,
            'login_url' => null === $this->loginRoute ? null : $this->pages->url($this->loginRoute),
        ]);
        // A link out of the page does not carry the token to another site.
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
