<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\Http;

use Phil\FormsBundle\Domain\Contract\AbandonmentCounts;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\Repository\FormRepository;
use Phil\FormsBundle\Domain\ValueObject\Field;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Counts one form left after the field named in `field`. The browser sends it as the page closes, where no CSRF token of
 * the form can follow: only a request the browser says comes from the site itself counts. Nothing of the request is kept
 * but the field's name.
 */
final readonly class AbandonmentController
{
    public function __construct(
        private FormRepository $forms,
        private AbandonmentCounts $counts,
        private bool $enabled = false,
    ) {
    }

    public function __invoke(Request $request, string $key): Response
    {
        $form = $this->enabled ? $this->forms->byKey($key) : null;

        if (!$form instanceof Form || !$form->isOpen()) {
            throw new NotFoundHttpException('No form counts its abandonments here.');
        }

        if (!$this->comesFromTheSite($request)) {
            throw new AccessDeniedHttpException('An abandonment is counted from the page of the form only.');
        }

        $name = $request->request->getString('field');

        if (!array_any($form->fields(), static fn (Field $field): bool => $field->name === $name)) {
            throw new UnprocessableEntityHttpException('The form has no such field.');
        }

        $this->counts->add($form, $name);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function comesFromTheSite(Request $request): bool
    {
        $site = $request->headers->get('Sec-Fetch-Site');

        return null === $site ? $request->getSchemeAndHttpHost() === $request->headers->get('Origin') : 'same-origin' === $site;
    }
}
