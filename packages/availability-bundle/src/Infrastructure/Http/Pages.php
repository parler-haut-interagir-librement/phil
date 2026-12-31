<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Http;

use Phil\AvailabilityBundle\Application\Contract\CurrentPerson;
use Phil\AvailabilityBundle\Application\Contract\ResourcePeople;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Infrastructure\Form\FormErrors;
use Phil\AvailabilityBundle\Infrastructure\Security\AvailabilityVoter;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * What the pages share: who may open them, the CSRF token, and responses no cache keeps.
 *
 * @internal
 */
final readonly class Pages
{
    public const string DOMAIN = 'phil_availability';

    /** A stateless token: it checks where a form was sent from, and needs no session. */
    public const string CSRF_TOKEN_ID = 'phil_availability';

    /** The lines of a list on one page. */
    public const int LINES = 50;

    public function __construct(
        private AuthorizationCheckerInterface $access,
        private CurrentPerson $person,
        private ResourcePeople $people,
        private ResourceRepository $resources,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        private TranslatorInterface $translator,
        private string $layout,
    ) {
    }

    public function manages(): bool
    {
        return $this->access->isGranted(AvailabilityVoter::MANAGE);
    }

    /**
     * @throws AccessDeniedException
     */
    public function enter(string $right = AvailabilityVoter::OWN): void
    {
        if (!$this->access->isGranted($right)) {
            throw new AccessDeniedException();
        }
    }

    /**
     * The resource when the reader may change its absences. Someone else's answers as one that does not exist.
     *
     * @throws AccessDeniedException when the reader has no resource at all
     * @throws NotFoundHttpException
     */
    public function resource(string $id): BookableResource
    {
        $this->enter();

        if (!$this->access->isGranted(AvailabilityVoter::OWN, $id)) {
            throw new NotFoundHttpException();
        }

        return $this->resources->get($id) ?? throw new NotFoundHttpException();
    }

    /**
     * The resources whose absences the reader may change.
     *
     * @return array<string, BookableResource> by identifier, by name
     */
    public function resources(): array
    {
        $resources = $this->resources->all();

        if (!$this->manages()) {
            $person = $this->person->current();
            $own = null === $person ? [] : $this->people->resourcesOf($person);
            $resources = array_filter($resources, static fn (BookableResource $resource): bool => \in_array($resource->id, $own, true));
        }

        return array_column($resources, null, 'id');
    }

    /**
     * Those a request can be forwarded to.
     *
     * @return array<string, string> the names by identifier
     */
    public function replacements(): array
    {
        return array_column(array_map(
            static fn (BookableResource $resource): array => ['id' => $resource->id, 'name' => $resource->name()],
            array_filter($this->resources->all(), static fn (BookableResource $resource): bool => $resource->isActive()),
        ), 'name', 'id');
    }

    /**
     * Whether the reader may read the reason of an absence: the person it is about does, and anyone when it is shown. A
     * manager who is not that person does not.
     */
    public function seesReason(StoredAbsence $absence): bool
    {
        return $absence->showsReason() || $this->isPerson($absence->resource()->id);
    }

    public function isPerson(string $resource): bool
    {
        $person = $this->person->current();

        return null !== $person && $person === $this->people->personOf($resource);
    }

    /**
     * @throws AccessDeniedException when the CSRF token is not the right one
     */
    public function check(Request $request): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $request->request->getString('_token')))) {
            throw new AccessDeniedException();
        }
    }

    /**
     * Adds to a field an error in the reader's language.
     *
     * @template T
     *
     * @param FormInterface<T>          $form
     * @param array<string, int|string> $parameters
     */
    public function refuse(FormInterface $form, string $error, array $parameters = []): void
    {
        $form->addError(new FormError($this->message($error, $parameters)));
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public function message(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, self::DOMAIN);
    }

    /**
     * @template T
     *
     * @param array<string, mixed>  $context
     * @param FormInterface<T>|null $form
     */
    public function render(string $template, array $context = [], ?FormInterface $form = null): Response
    {
        $refused = $form instanceof FormInterface && $form->isSubmitted() && !$form->isValid();

        if ($form instanceof FormInterface) {
            $view = $form->createView();
            $context += ['form' => $view, 'errors' => $refused ? FormErrors::of($form, $view) : []];
        }

        $html = $this->twig->render('@PhilAvailability/'.$template.'.html.twig', ['layout' => $this->layout, 'manages' => $this->manages(), 'saved' => null, 'errors' => [], ...$context]);

        return $this->secure(new Response($html, $refused ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @param array<string, string> $parameters
     */
    public function redirect(string $route, array $parameters = []): Response
    {
        return $this->secure(new RedirectResponse($this->urls->generate($route, $parameters), Response::HTTP_SEE_OTHER));
    }

    /**
     * What was just done, as the address says it after a redirection: only what the page knows how to say.
     *
     * @param list<string> $known
     */
    public static function saved(Request $request, array $known): ?string
    {
        $saved = $request->query->getString('saved');

        return \in_array($saved, $known, true) ? $saved : null;
    }

    /**
     * The page asked for, the last one past the end of the list.
     *
     * @return array{page: int, pages: int, offset: int}
     */
    public static function paginate(Request $request, int $lines): array
    {
        $asked = $request->query->getString('page');
        $pages = max(1, (int) ceil($lines / self::LINES));
        $page = max(1, min($pages, 1 === preg_match('/^\d{1,7}$/D', $asked) ? (int) $asked : 1));

        return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * self::LINES];
    }

    private function secure(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
