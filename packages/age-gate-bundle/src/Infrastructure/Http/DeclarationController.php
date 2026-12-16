<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Infrastructure\Http;

use Phil\AgeGate\Exception\InvalidAgeSignal;
use Phil\AgeGateBundle\Application\AgeCheck;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Answers the age form: the bracket chosen becomes the visitor's signal for the visit, unless one already stands, so
 * that going back to answer again undoes no refusal. The visitor then goes back to the page they answered from.
 */
final readonly class DeclarationController
{
    public const string ROUTE = 'phil_age_gate_declaration';

    public const string BRACKET = 'age_bracket';

    public const string TARGET = '_target';

    public const string TOKEN = '_token';

    public function __construct(
        private AgeCheck $check,
        private DeclarationGuard $guard,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $form = $request->request;

        if (!$this->guard->isTrusted($form->getString(self::TOKEN))) {
            throw new AccessDeniedHttpException('The age form came without its CSRF token.');
        }

        try {
            $this->check->declare($form->getString(self::BRACKET));
        } catch (InvalidAgeSignal $invalidAgeSignal) {
            throw new UnprocessableEntityHttpException($invalidAgeSignal->getMessage(), $invalidAgeSignal);
        }

        return new RedirectResponse(DeclarationGuard::target($form->getString(self::TARGET)), Response::HTTP_SEE_OTHER);
    }
}
