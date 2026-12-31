<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * What the pages share: their templates, rendered in the layout the configuration names and never kept by a shared
 * cache, the roles they ask for — refused to all when the application has no security —, and the way back after a gesture.
 */
final readonly class Pages
{
    /** The flash messages of the pages: keys of the translations. */
    public const string FLASH = 'phil_equipment_rental';

    /** The furthest page of a list. */
    private const int LAST_PAGE = 1000;

    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private string $layout,
        private string $counter,
        private string $admin,
        private ?AuthorizationCheckerInterface $authorizationChecker = null,
    ) {
    }

    /**
     * @throws AccessDeniedException when the person does not have the role of the counter
     */
    public function denyUnlessCounter(): void
    {
        $this->denyUnless($this->counter);
    }

    /**
     * @throws AccessDeniedException when the person does not have the role of the equipment and the kits
     */
    public function denyUnlessAdmin(): void
    {
        $this->denyUnless($this->admin);
    }

    /**
     * @param array<string, mixed> $context a form refused makes the response a 422
     */
    public function render(string $template, array $context = [], bool $refused = false): Response
    {
        return new Response(
            $this->twig->render('@PhilEquipmentRental/'.$template.'.html.twig', $context + ['layout' => $this->layout, 'is_admin' => true === $this->authorizationChecker?->isGranted($this->admin)]),
            $refused ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
            ['Cache-Control' => 'private, no-cache'],
        );
    }

    /**
     * Leaves after a gesture, saying on the next page what was done.
     *
     * @param array<string, string> $parameters
     */
    public function done(Request $request, string $message, string $route, array $parameters = []): RedirectResponse
    {
        if ($request->hasSession() && ($session = $request->getSession()) instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add(self::FLASH, $message);
        }

        return new RedirectResponse($this->path($route, $parameters), Response::HTTP_SEE_OTHER);
    }

    /**
     * @param array<string, string> $parameters
     */
    public function path(string $route, array $parameters = []): string
    {
        return $this->urls->generate($route, $parameters);
    }

    /**
     * The page of a list the address asks for, from 1.
     *
     * @return int<1, 1000>
     */
    public static function number(Request $request): int
    {
        return max(1, min(self::LAST_PAGE, $request->query->getInt('page', 1)));
    }

    /**
     * @param FormInterface<covariant mixed> $form
     */
    public static function isRefused(FormInterface $form): bool
    {
        return $form->isSubmitted() && !$form->isValid();
    }

    private function denyUnless(string $role): void
    {
        if (true !== $this->authorizationChecker?->isGranted($role)) {
            $exception = new AccessDeniedException();
            $exception->setAttributes([$role]);

            throw $exception;
        }
    }
}
