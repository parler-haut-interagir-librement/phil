<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Http;

use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\Ddd\Exception\DomainError;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Claim\ClaimObstacle;
use Phil\DirectoryBundle\Application\Claim\Claims;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\Genres;
use Phil\DirectoryBundle\Domain\Enum\ClaimRole;
use Phil\DirectoryBundle\Domain\Enum\FormerAuthor;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Infrastructure\Form\ClaimDecisionType;
use Phil\DirectoryBundle\Infrastructure\Form\FormErrors;
use Phil\DirectoryBundle\Infrastructure\Form\WordsType;
use Phil\DirectoryBundle\Infrastructure\Routing\DirectoryRoutes;
use Phil\DirectoryBundle\Infrastructure\Security\Actors;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The claims of a genre: the page where someone signed in says that a listing is theirs, follows what became of it and
 * takes it back, and the one where the administrators answer those that wait.
 */
final readonly class ClaimController
{
    private FormErrors $errors;

    public function __construct(
        private Claims $claims,
        private Directory $directory,
        private Genres $genres,
        private Actors $actors,
        private FormFactoryInterface $forms,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        ?TranslatorInterface $translator = null,
    ) {
        $this->errors = new FormErrors($translator);
    }

    public function claim(string $genre, string $id, Request $request): Response
    {
        $actor = $this->actors->current();

        if (null === $actor->user) {
            throw new AccessDeniedHttpException('Only someone signed in claims a listing.');
        }

        [$reference, $title] = $this->online($genre, $id, $request->getLocale());
        $form = $this->forms->createNamedBuilder('claim', FormType::class)
            ->add('proof', WordsType::class, ['label' => 'phil_directory.claim_proof', 'help' => 'phil_directory.claim_proof_help', 'help_translation_parameters' => ['%count%' => $this->claims->proofMonths()]])
            ->getForm()
            ->handleRequest($request);
        $withdraw = $this->forms->createNamedBuilder('withdraw', FormType::class)->add('confirm', HiddenType::class)->getForm()->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && !$this->claims->obstacle($reference, $actor) instanceof ClaimObstacle) {
            $this->attempt(fn () => $this->claims->ask($reference, $request->getLocale(), $this->text($form->get('proof')), $actor));

            return $this->back($genre, 'claim', ['id' => $id]);
        }

        if ($withdraw->isSubmitted() && $withdraw->isValid()) {
            $this->attempt(fn () => $this->claims->withdraw($reference, $actor));

            return $this->back($genre, 'claim', ['id' => $id]);
        }

        return $this->render('claim', [
            'genre' => $this->genres->get($genre),
            'id' => $id,
            'title' => $title,
            'claim' => $this->claims->of($reference, $actor),
            'obstacle' => $this->claims->obstacle($reference, $actor)?->value,
            'form' => $form->createView(),
            'withdraw' => $withdraw->createView(),
        ], $form->isSubmitted() && !$form->isValid());
    }

    public function claims(string $genre, Request $request): Response
    {
        $this->administrator();

        return $this->waiting($genre, $request);
    }

    public function decide(string $genre, string $claim, Request $request): Response
    {
        $actor = $this->administrator();

        try {
            $asked = $this->claims->find(ClaimId::fromString($claim));
            $listing = $this->directory->listing(ContentReference::of(Directory::RESOURCE_KEY, $asked->listing()->toString()));
        } catch (DomainError $domainError) {
            throw new NotFoundHttpException($domainError->getMessage(), $domainError);
        }

        if ($listing->genre() !== $genre) {
            throw new NotFoundHttpException(\sprintf('The genre "%s" has no claim %s.', $genre, $claim));
        }

        $form = $this->decision($asked, $listing)->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->back($genre, 'claims');
        }

        if ($form->isValid()) {
            try {
                $this->answer($asked, $form, $actor);

                return $this->back($genre, 'claims');
            } catch (DomainError) {
                // Decided by another administrator meanwhile, or as many editors as a listing may have.
                $form->addError($this->errors->error($asked->isPending() ? 'phil_directory.claim_editors_full' : 'phil_directory.claim_decided'));
            }
        }

        return $this->waiting($genre, $request, $asked, $form);
    }

    /**
     * @param FormInterface<array<string, mixed>|null> $form
     */
    private function answer(ListingClaim $claim, FormInterface $form, Actor $actor): void
    {
        if (ClaimDecisionType::refuses($form->get('refuse'))) {
            $this->claims->refuse($claim->id(), $this->text($form->get('reason')), $actor);

            return;
        }

        $role = $form->get('role')->getData();
        $former = $form->has('former_author') ? $form->get('former_author')->getData() : null;
        $this->claims->accept($claim->id(), $role instanceof ClaimRole ? $role : ClaimRole::Editor, $actor, $former instanceof FormerAuthor ? $former : null);
    }

    /**
     * @param ?FormInterface<array<string, mixed>|null> $answered the form of the claim just answered, with its errors
     */
    private function waiting(string $genre, Request $request, ?ListingClaim $claim = null, ?FormInterface $answered = null): Response
    {
        $claims = [];

        foreach ($this->claims->waiting($genre) as $waiting) {
            $mine = $claim instanceof ListingClaim && $claim->id()->equals($waiting->id());
            $listing = $this->directory->listing(ContentReference::of(Directory::RESOURCE_KEY, $waiting->listing()->toString()));
            $claims[] = $this->shown($waiting, $request) + [
                'form' => ($mine && $answered instanceof FormInterface ? $answered : $this->decision($waiting, $listing))->createView(),
            ];
        }

        return $this->render('claims', [
            'genre' => $this->genres->get($genre),
            'claims' => $claims,
            'errors' => $answered?->createView(),
            'answered' => array_map(fn (ListingClaim $claim): array => $this->shown($claim, $request), $this->claims->answered($genre)),
            'proof_months' => $this->claims->proofMonths(),
        ], $answered instanceof FormInterface);
    }

    /**
     * @return array{claim: ListingClaim, id: string, title: string}
     */
    private function shown(ListingClaim $claim, Request $request): array
    {
        $id = $claim->listing()->toString();

        return ['claim' => $claim, 'id' => $id, 'title' => $this->directory->title(ContentReference::of(Directory::RESOURCE_KEY, $id), $request->getLocale()) ?? $id];
    }

    /**
     * @return FormInterface<array<string, mixed>|null>
     */
    private function decision(ListingClaim $claim, Listing $listing): FormInterface
    {
        // A page holds several: each has its own name, so that no two fields share an identifier.
        return $this->forms->createNamed('decision_'.$claim->id()->toString(), ClaimDecisionType::class, null, ['author' => $listing->author()]);
    }

    /**
     * A listing of the genre visitors are served; one that waits, is offline or hidden is not found, as one that does
     * not exist.
     *
     * @return array{ContentReference, string}
     */
    private function online(string $genre, string $id, string $locale): array
    {
        $reference = ContentReference::of(Directory::RESOURCE_KEY, $id);

        if (!$this->directory->isOnline($reference, $locale) || $this->directory->listing($reference)->genre() !== $genre) {
            throw new NotFoundHttpException(\sprintf('The genre "%s" has no listing %s.', $genre, $id));
        }

        return [$reference, $this->directory->title($reference, $locale) ?? $id];
    }

    /**
     * Runs what may be refused because the page is older than the claim: the page read again says where it stands.
     */
    private function attempt(callable $change): void
    {
        try {
            $change();
        } catch (DomainError) {
            return;
        }
    }

    private function administrator(): Actor
    {
        $actor = $this->actors->current();

        return $actor->admin ? $actor : throw new AccessDeniedHttpException('Only the administrators answer the claims.');
    }

    /**
     * @param FormInterface<mixed> $field
     */
    private function text(FormInterface $field): string
    {
        $text = $field->getData();

        return \is_string($text) ? $text : '';
    }

    /**
     * @param array<string, string> $parameters
     */
    private function back(string $genre, string $action, array $parameters = []): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate(DirectoryRoutes::name($genre, $action), $parameters));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $page, array $context, bool $refused): Response
    {
        $response = new Response($this->twig->render('@PhilDirectory/'.$page.'.html.twig', $context), $refused ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
