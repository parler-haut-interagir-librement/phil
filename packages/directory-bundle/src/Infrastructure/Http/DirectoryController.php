<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Http;

use DateTimeImmutable;
use Phil\Address\AddressArray;
use Phil\Contact\ContactCardArray;
use Phil\ContentBundle\Domain\Exception\SlugTaken;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\Ddd\Exception\DomainError;
use Phil\DirectoryBundle\Application\Actor;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Application\GenreData;
use Phil\DirectoryBundle\Application\Genres;
use Phil\DirectoryBundle\Application\ListingCategory;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Infrastructure\Form\EditorsType;
use Phil\DirectoryBundle\Infrastructure\Form\FormErrors;
use Phil\DirectoryBundle\Infrastructure\Form\ListingType;
use Phil\DirectoryBundle\Infrastructure\Form\WordsType;
use Phil\DirectoryBundle\Infrastructure\Routing\DirectoryRoutes;
use Phil\DirectoryBundle\Infrastructure\Security\Actors;
use Phil\IndexingConsent\Indexing;
use Phil\IndexingConsent\IndexingPolicy;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The pages of a genre: its listings, a listing, the forms that add and change one, its editors and who finds it, its
 * history, and the answer to its draft. The genre comes with the route, from `DirectoryRoutes`.
 *
 * The page of a listing its author withdrew from search engines tells robots `noindex, noarchive`, in its
 * `X-Robots-Tag` header and its `<meta name="robots">`, and carries the choice under
 * `IndexingPolicy::REQUEST_ATTRIBUTE` for the structured data of the page.
 */
final readonly class DirectoryController
{
    private FormErrors $errors;

    public function __construct(
        private Directory $directory,
        private Genres $genres,
        private Actors $actors,
        private FormFactoryInterface $forms,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private GenreData $genreData = new GenreData(),
        private int $pageSize = 50,
        ?TranslatorInterface $translator = null,
    ) {
        $this->errors = new FormErrors($translator);
    }

    /**
     * A page of the listings of a genre, `?page=2` and after, read by `PageQuery`; a page past the last is not found. A
     * genre with categories is listed by one of them with `?category=`, by its key; one it does not have is not found.
     */
    public function index(string $genre, Request $request, #[MapQueryString(serializationContext: [AbstractNormalizer::SKIP_INVALID_ATTRIBUTES => true])] PageQuery $query): Response
    {
        $page = $query->page;
        $declared = $this->genres->get($genre);
        $categories = $this->genreData->allCategories($declared, $request->getLocale());
        $category = null === $declared->categories || null === $query->category ? null : array_find($categories, static fn (ListingCategory $category): bool => $category->key === $query->category)
            ?? throw new NotFoundHttpException(\sprintf('The genre "%s" has no category "%s".', $genre, $query->category));
        $listings = $this->directory->published($genre, $request->getLocale(), ($page - 1) * $this->pageSize, $this->pageSize + 1, category: $category?->key, withClosed: $declared->listClosed);

        if ($page > 1 && [] === $listings) {
            throw new NotFoundHttpException(\sprintf('The genre "%s" has no page %d.', $genre, $page));
        }

        return $this->render('index', [
            'genre' => $declared,
            'categories' => $categories,
            'category' => $category,
            'listings' => \array_slice($listings, 0, $this->pageSize),
            'page' => $page,
            'next' => \count($listings) > $this->pageSize,
        ]);
    }

    public function show(string $genre, string $slug, Request $request): Response
    {
        $page = $this->directory->find($genre, $slug, $request->getLocale()) ?? throw new NotFoundHttpException(\sprintf('The genre "%s" has no listing "%s".', $genre, $slug));

        if (null !== $page->movedTo) {
            return new RedirectResponse($this->route($genre, 'show', ['slug' => $page->movedTo]), Response::HTTP_MOVED_PERMANENTLY);
        }

        // The choice of the author is carried by the request, for whatever else reads the page: its structured data.
        $indexing = $page->listing->indexing();
        $request->attributes->set(IndexingPolicy::REQUEST_ATTRIBUTE, $indexing);
        $declared = $this->genres->get($genre);
        $response = $this->render('show', [
            'genre' => $declared,
            'page' => $page,
            'listing' => $page->listing,
            'data' => $page->data,
            'related' => $this->directory->related($page->reference, $request->getLocale()),
            'fields' => $this->genreData->fields($declared, $page->data),
            'categories' => $this->genreData->categories($declared, $page->reference, $page->data, $request->getLocale()),
            'hours' => $this->genreData->hours($declared, $page->data),
            'contacts' => $this->genreData->contacts($declared, $page->data),
            'prices' => $this->genreData->prices($declared, $page->data),
            'address' => $declared->contactDetails && isset($page->data['address']) ? AddressArray::to($page->data['address']) : null,
            'contact' => $declared->contactDetails && isset($page->data['contact']) ? ContactCardArray::to($page->data['contact']) : null,
            'robots' => $indexing->robots(),
        ]);

        if (null !== $indexing->robots()) {
            $response->headers->set('X-Robots-Tag', $indexing->robots());
        }

        return $response;
    }

    public function new(string $genre, Request $request): Response
    {
        $actor = $this->signedIn();
        $form = $this->forms->create(ListingType::class, null, $this->genreOptions($genre, $request->getLocale()) + ['relations' => $this->relations($genre, $request->getLocale())])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $reference = $this->directory->create($genre, $request->getLocale(), ListingType::toContent($this->data($form)), $actor);

                return new RedirectResponse($this->route($genre, 'edit', ['id' => $reference->resourceId]));
            } catch (SlugTaken) {
                $form->get('slug')->addError($this->errors->error('phil_directory.slug_taken'));
            } catch (DomainError $refused) {
                $form->addError(new FormError($refused->getMessage()));
            }
        }

        return $this->render('form', ['genre' => $this->genres->get($genre), 'form' => $form->createView(), 'listing' => null], $form);
    }

    public function edit(string $genre, string $id, Request $request): Response
    {
        [$reference, $listing] = $this->listing($genre, $id);
        $actor = $this->actors->current();

        if (!$this->directory->mayEdit($listing, $actor)) {
            throw new AccessDeniedHttpException('Only the author of a listing, its editors and the administrators change it.');
        }

        $draft = $this->draft($reference, $request->getLocale());
        $declared = $this->genres->get($genre);
        // A category merged into another since the draft was written is replaced by the one that took its place.
        $draft['categories'] = array_column($this->genreData->categories($declared, $reference, $draft, $request->getLocale()), 'id');
        $form = $this->forms->create(ListingType::class, ListingType::fromContent($draft, $declared), $this->genreOptions($genre, $request->getLocale()) + ['relations' => $this->relations($genre, $request->getLocale(), $id, \is_array($draft['related'] ?? null) ? $draft['related'] : [])])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->directory->edit($reference, $request->getLocale(), ListingType::toContent($this->data($form)), $actor);

                return new RedirectResponse($this->route($genre, 'edit', ['id' => $id]));
            } catch (SlugTaken) {
                $form->get('slug')->addError($this->errors->error('phil_directory.slug_taken'));
            } catch (DomainError $refused) {
                $form->addError(new FormError($refused->getMessage()));
            }
        }

        return $this->render('form', [
            'genre' => $this->genres->get($genre),
            'form' => $form->createView(),
            'listing' => $listing,
            'id' => $id,
            'refusal' => $this->directory->refusal($reference, $request->getLocale()),
            'online' => $this->directory->isOnline($reference, $request->getLocale()),
            'confirm' => $this->confirmation('confirm')->createView(),
        ], $form);
    }

    public function editors(string $genre, string $id, Request $request): Response
    {
        [$reference, $listing] = $this->listing($genre, $id);
        $actor = $this->actors->current();

        if (!$this->directory->mayManageEditors($listing, $actor)) {
            throw new AccessDeniedHttpException('Only the author of a listing and the administrators name its editors.');
        }

        $form = $this->forms->create(EditorsType::class, null, [
            'editors' => $listing->editors(),
            'indexing' => $listing->indexing(),
            'closed' => $listing->isClosed(),
            'closed_on' => $listing->closedOn(),
            'latest_closing' => $this->directory->latestClosing(),
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->changeEditors($reference, $this->data($form), $actor);

                return new RedirectResponse($this->route($genre, 'editors', ['id' => $id]));
            } catch (DomainError $refused) {
                $form->addError(new FormError($refused->getMessage()));
            }
        }

        return $this->render('editors', ['genre' => $this->genres->get($genre), 'form' => $form->createView(), 'listing' => $listing, 'id' => $id], $form);
    }

    public function history(string $genre, string $id, Request $request): Response
    {
        [$reference, $listing] = $this->listing($genre, $id);

        if (!$this->directory->mayEdit($listing, $this->actors->current())) {
            throw new AccessDeniedHttpException('Only the author of a listing, its editors and the administrators read its history.');
        }

        return $this->historyPage($genre, $reference, $listing, $request, $this->confirmation('publish'), $this->refusalForm());
    }

    public function publish(string $genre, string $id, Request $request): Response
    {
        [$reference, $listing] = $this->listing($genre, $id);
        $form = $this->confirmation('publish')->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            throw new AccessDeniedHttpException('A publication is asked by the form of the history.');
        }

        try {
            $this->directory->publish($reference, $request->getLocale(), $this->actors->current());
        } catch (SlugTaken) {
            // Free when the draft was written, the address went to another listing since.
            $form->addError($this->errors->error('phil_directory.slug_taken'));

            return $this->historyPage($genre, $reference, $listing, $request, $form, $this->refusalForm());
        } catch (DomainError $domainError) {
            throw new AccessDeniedHttpException($domainError->getMessage(), $domainError);
        }

        return new RedirectResponse($this->route($genre, 'history', ['id' => $id]));
    }

    /**
     * Answers the draft that waits with why it is not published.
     */
    public function refuse(string $genre, string $id, Request $request): Response
    {
        [$reference, $listing] = $this->listing($genre, $id);
        $actor = $this->actors->current();

        if (!$actor->admin) {
            throw new AccessDeniedHttpException('Only an administrator refuses the draft of a listing.');
        }

        $form = $this->refusalForm()->handleRequest($request);

        if ($form->isSubmitted() && !$form->isValid()) {
            return $this->historyPage($genre, $reference, $listing, $request, $this->confirmation('publish'), $form);
        }

        $reason = $form->isSubmitted() ? $form->get('reason')->getData() : null;

        if (\is_string($reason)) {
            try {
                $this->directory->refuse($reference, $request->getLocale(), $reason, $actor);
            } catch (ListingRefused) {
                // Published or withdrawn meanwhile: the history says where the listing stands.
            }
        }

        return new RedirectResponse($this->route($genre, 'history', ['id' => $id]));
    }

    /**
     * Says that what the listing tells is still true.
     */
    public function confirm(string $genre, string $id, Request $request): RedirectResponse
    {
        [$reference, $listing] = $this->listing($genre, $id);
        $actor = $this->actors->current();
        $form = $this->confirmation('confirm')->handleRequest($request);

        if (!$this->directory->mayEdit($listing, $actor) || !$form->isSubmitted() || !$form->isValid()) {
            throw new AccessDeniedHttpException('Only the author of a listing, its editors and the administrators say that it is still true, by the form of its page.');
        }

        $this->directory->confirm($reference, $actor);

        return new RedirectResponse($this->route($genre, 'edit', ['id' => $id]));
    }

    /**
     * @param FormInterface<mixed> $publish
     * @param FormInterface<mixed> $refuse
     */
    private function historyPage(string $genre, ContentReference $reference, Listing $listing, Request $request, FormInterface $publish, FormInterface $refuse): Response
    {
        return $this->render('history', [
            'genre' => $this->genres->get($genre),
            'listing' => $listing,
            'id' => $reference->resourceId,
            'versions' => $this->directory->history($reference, $request->getLocale()),
            'refusal' => $this->directory->refusal($reference, $request->getLocale()),
            'publish' => $publish->createView(),
            'refuse' => $refuse->createView(),
        ], $publish->isSubmitted() ? $publish : $refuse);
    }

    /**
     * The options of the listing's form for what its genre adds.
     *
     * @return array{fields: string|null, categories: array<string, string>, opening_hours: bool, contacts: bool, prices: bool}
     */
    private function genreOptions(string $genre, string $locale): array
    {
        $declared = $this->genres->get($genre);
        $categories = [];

        foreach ($this->genreData->allCategories($declared, $locale) as $category) {
            $categories[$category->id] = str_repeat('— ', $category->depth).$category->name;
        }

        return ['fields' => $declared->fields, 'categories' => $categories, 'opening_hours' => $declared->openingHours, 'contacts' => $declared->contacts, 'prices' => $declared->prices];
    }

    /**
     * The choices of each relation of a genre: the published listings of its other genre, titled, the listing itself
     * left out; and the listings it already names that are not published, titled by their draft, so that saving the
     * form keeps them.
     *
     * @param array<array-key, mixed> $stored the related listings of the draft
     *
     * @return list<array{key: string, title: string, multiple: bool, choices: array<string, string>}>
     */
    private function relations(string $genre, string $locale, ?string $self = null, array $stored = []): array
    {
        $fields = [];

        foreach ($this->directory->relationsFrom($genre) as $relation) {
            $choices = [];

            foreach ($this->directory->published($relation->to, $locale) as $content) {
                if ($content->reference->resourceId !== $self) {
                    $choices[$content->reference->resourceId] = $content->title();
                }
            }

            foreach (\is_array($stored[$relation->key] ?? null) ? $stored[$relation->key] : [] as $id) {
                if (\is_string($id) && !isset($choices[$id])) {
                    $title = $this->draft(ContentReference::of(Directory::RESOURCE_KEY, $id), $locale)['excerptTitle'] ?? null;
                    $choices[$id] = \is_string($title) ? $title : $id;
                }
            }

            $fields[] = ['key' => $relation->key, 'title' => $relation->title, 'multiple' => $relation->multiple, 'choices' => $choices];
        }

        return $fields;
    }

    /**
     * @return FormInterface<mixed>
     */
    private function refusalForm(): FormInterface
    {
        return $this->forms->createNamedBuilder('refuse', FormType::class)
            ->add('reason', WordsType::class, ['label' => 'phil_directory.refusal_reason', 'help' => 'phil_directory.refusal_help'])
            ->getForm();
    }

    /**
     * A form of one button, protected against forgery when the application protects its forms.
     *
     * @return FormInterface<mixed>
     */
    private function confirmation(string $name): FormInterface
    {
        return $this->forms->createNamedBuilder($name, FormType::class)->add('confirm', HiddenType::class)->getForm();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function changeEditors(ContentReference $reference, array $data, Actor $actor): void
    {
        $add = $data['add'] ?? null;
        $remove = $data['remove'] ?? [];
        $indexing = $data['indexing'] ?? null;

        if ($indexing instanceof Indexing) {
            $this->directory->changeIndexing($reference, $indexing, $actor);
        }

        $closed = $data['closed'] ?? null;
        $closedOn = $data['closedOn'] ?? null;

        if (true === $closed) {
            $this->directory->close($reference, $closedOn instanceof DateTimeImmutable ? $closedOn : null, $actor);
        } elseif (false === $closed) {
            $this->directory->reopen($reference, $actor);
        }

        if (\is_string($add)) {
            $this->directory->addEditor($reference, $add, $actor);
        }

        foreach (\is_array($remove) ? $remove : [] as $editor) {
            if (\is_string($editor)) {
                $this->directory->removeEditor($reference, $editor, $actor);
            }
        }
    }

    /**
     * @return array{ContentReference, Listing}
     */
    private function listing(string $genre, string $id): array
    {
        try {
            $reference = ContentReference::of(Directory::RESOURCE_KEY, $id);
            $listing = $this->directory->listing($reference);
        } catch (DomainError $domainError) {
            throw new NotFoundHttpException($domainError->getMessage(), $domainError);
        }

        if ($listing->genre() !== $this->genres->get($genre)->key) {
            throw new NotFoundHttpException(\sprintf('The genre "%s" has no listing %s.', $genre, $id));
        }

        return [$reference, $listing];
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(ContentReference $reference, string $locale): array
    {
        try {
            return $this->directory->draft($reference, $locale);
        } catch (DomainError) {
            return [];
        }
    }

    private function signedIn(): Actor
    {
        $actor = $this->actors->current();

        return null === $actor->user ? throw new AccessDeniedHttpException('Only someone signed in writes a listing.') : $actor;
    }

    /**
     * @template T of array<string, mixed>|null
     *
     * @param FormInterface<T> $form
     *
     * @return array<string, mixed>
     */
    private function data(FormInterface $form): array
    {
        return $form->getData() ?? [];
    }

    /**
     * @param array<string, string> $parameters
     */
    private function route(string $genre, string $action, array $parameters = []): string
    {
        return $this->urls->generate(DirectoryRoutes::name($genre, $action), $parameters);
    }

    /**
     * @template T
     *
     * @param array<string, mixed> $context
     * @param ?FormInterface<T>    $form
     */
    private function render(string $page, array $context, ?FormInterface $form = null): Response
    {
        $status = $form instanceof FormInterface && $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

        return new Response($this->twig->render('@PhilDirectory/'.$page.'.html.twig', $context), $status);
    }
}
