<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Infrastructure\Twig;

use Phil\AgeGate\AgeBracket;
use Phil\AgeGate\AgeBrackets;
use Phil\AgeGateBundle\Application\AgeCheck;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationController;
use Phil\AgeGateBundle\Infrastructure\Http\DeclarationGuard;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * `phil_age_gate_form()`: the neutral age form while the visitor has given no signal, nothing once they have. It takes
 * no content: every bracket of the site is offered, none chosen in advance, so the screen never tells which answer
 * opens the page.
 */
final readonly class AgeGateFormExtension
{
    public const string TEMPLATE = '@PhilAgeGate/declaration.html.twig';

    public function __construct(
        private AgeCheck $check,
        private DeclarationGuard $guard,
        private UrlGeneratorInterface $urls,
        private RequestStack $requests,
    ) {
    }

    #[AsTwigFunction(name: 'phil_age_gate_form', needsEnvironment: true, isSafe: ['html'])]
    public function form(Environment $twig): string
    {
        if ($this->check->hasSignal()) {
            return '';
        }

        return $twig->render(self::TEMPLATE, [
            'action' => $this->urls->generate(DeclarationController::ROUTE),
            'token' => $this->guard->token(),
            'target_path' => DeclarationGuard::target($this->requests->getCurrentRequest()?->getRequestUri() ?? '/'),
            'brackets' => self::choices($this->check->brackets()),
            'fields' => ['bracket' => DeclarationController::BRACKET, 'target' => DeclarationController::TARGET, 'token' => DeclarationController::TOKEN],
        ]);
    }

    /**
     * Each bracket's key and the message of the catalog `phil_age_gate` that words it.
     *
     * @return list<array{key: string, message: string, parameters: array<string, int>}>
     */
    public static function choices(AgeBrackets $brackets): array
    {
        return array_map(static fn (AgeBracket $bracket): array => ['key' => $bracket->key(), ...self::wording($bracket)], $brackets->brackets);
    }

    /**
     * @return array{message: string, parameters: array<string, int>}
     */
    private static function wording(AgeBracket $bracket): array
    {
        return match (true) {
            null === $bracket->maximum => ['message' => 'bracket.over', 'parameters' => ['%minimum%' => $bracket->minimum]],
            0 === $bracket->minimum => ['message' => 'bracket.under', 'parameters' => ['%age%' => $bracket->maximum + 1]],
            $bracket->minimum === $bracket->maximum => ['message' => 'bracket.exactly', 'parameters' => ['%age%' => $bracket->minimum]],
            default => ['message' => 'bracket.between', 'parameters' => ['%minimum%' => $bracket->minimum, '%maximum%' => $bracket->maximum]],
        };
    }
}
