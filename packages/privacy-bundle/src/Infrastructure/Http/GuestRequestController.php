<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Http;

use Phil\EmailAddress\Exception\InvalidEmailAddress;
use Phil\PrivacyBundle\Application\Exception\ErasureIncomplete;
use Phil\PrivacyBundle\Application\Exception\TooManyGuestRequests;
use Phil\PrivacyBundle\Application\GuestRequest\GuestRequests;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRequest;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRequestKind;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The access, erasure and rectification requests of people without an account: a form that sends a link, and the page
 * that link opens. A rectification is offered only while an inbox takes them.
 *
 * The form answers the same page whether the address is known or not. The page of the link acts only through its own
 * form, so that a mail scanner that follows the link changes nothing, and it sends no `Referer`: the link carries its
 * secret. Every page is `404` while `guest_requests.enabled` is false.
 */
final readonly class GuestRequestController
{
    public function __construct(
        private PrivacyPages $pages,
        private ?GuestRequests $guests,
    ) {
    }

    public function request(Request $request): Response
    {
        $guests = $this->guests();

        $rectification = $guests->acceptsRectifications();

        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->pages->render('guest/request', ['error' => null, 'rectification' => $rectification]);
        }

        $this->pages->guardForm($request);
        $kind = GuestRequestKind::tryFrom($request->request->getString('kind'));

        if (null === $kind || (GuestRequestKind::Rectification === $kind && !$rectification)) {
            throw new BadRequestHttpException($rectification ? 'The kind of request is "access", "erasure" or "rectification".' : 'The kind of request is "access" or "erasure".');
        }

        try {
            $guests->submit($kind, $request->request->getString('email'), $this->client($request));
        } catch (TooManyGuestRequests $tooMany) {
            $response = $this->pages->render('guest/request', ['error' => 'guest.error.too_many', 'rectification' => $rectification], Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) $tooMany->retryAfter());

            return $response;
        } catch (InvalidEmailAddress) {
            return $this->pages->render('guest/request', ['error' => 'guest.error.address', 'rectification' => $rectification], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->pages->render('guest/sent');
    }

    /**
     * What one client's requests are counted under: an IPv4 address, or the /64 network of an IPv6 one, whose addresses
     * one household holds by the billion.
     */
    private function client(Request $request): string
    {
        $address = $request->getClientIp() ?? 'unknown';

        return IpUtils::checkIp($address, '::/0') ? IpUtils::anonymize($address, 0, 8) : $address;
    }

    public function confirm(Request $request, string $id): Response
    {
        $guests = $this->guests();

        if (!$request->isMethod(Request::METHOD_POST)) {
            $token = $request->query->getString('token');
            $pending = $guests->open($id, $token);

            return $this->private($pending instanceof GuestRequest
                ? $this->pages->render('guest/confirm', ['id' => $id, 'token' => $token, 'kind' => $pending->kind->value, 'incomplete' => false, 'error' => null, 'correction' => ''])
                : $this->invalid());
        }

        $this->pages->guardForm($request);
        $token = $request->request->getString('token');
        $kind = $request->request->getString('kind');

        if (GuestRequestKind::Access->value === $kind) {
            $zip = $guests->access($id, $token);

            return $this->private(null === $zip ? $this->invalid() : PrivacyPages::archive($zip));
        }

        if (GuestRequestKind::Rectification->value === $kind) {
            return $this->private($this->rectify($guests, $id, $token, $request->request->getString('correction')));
        }

        if ($guests->erasesAsAWorkflow()) {
            $started = $guests->startErasure($id, $token);

            return $this->private(null === $started ? $this->invalid() : $this->pages->render('guest/erasure_started', ['erasure_id' => $started[0]->id, 'token' => $started[1]]));
        }

        try {
            $reports = $guests->erase($id, $token);
        } catch (ErasureIncomplete) {
            return $this->private($this->pages->render('guest/confirm', ['id' => $id, 'token' => $token, 'kind' => GuestRequestKind::Erasure->value, 'incomplete' => true, 'error' => null, 'correction' => ''], Response::HTTP_SERVICE_UNAVAILABLE));
        }

        return $this->private(null === $reports ? $this->invalid() : $this->pages->render('guest/erased'));
    }

    private function rectify(GuestRequests $guests, string $id, string $token, string $correction): Response
    {
        try {
            $handed = $guests->rectify($id, $token, $correction);
        } catch (InvalidPrivacyValue) {
            return $this->pages->render('guest/confirm', ['id' => $id, 'token' => $token, 'kind' => GuestRequestKind::Rectification->value, 'incomplete' => false, 'error' => 'guest.error.correction', 'correction' => $correction], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $handed ? $this->pages->render('guest/rectification_sent') : $this->invalid();
    }

    private function guests(): GuestRequests
    {
        return $this->guests ?? throw new NotFoundHttpException();
    }

    private function invalid(): Response
    {
        return $this->pages->render('guest/invalid', [], Response::HTTP_NOT_FOUND);
    }

    private function private(Response $response): Response
    {
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
