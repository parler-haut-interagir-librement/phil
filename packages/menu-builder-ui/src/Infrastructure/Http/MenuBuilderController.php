<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Infrastructure\Http;

use Locale;
use Phil\MenuBuilderUi\Application\Contract\MenuAccess;
use Phil\MenuBuilderUi\Application\Destinations;
use Phil\MenuBuilderUi\Application\MenuEditor;
use Phil\MenuBuilderUi\Application\OutlineItems;
use Phil\MenuBuilderUi\Application\StoredMenu;
use Phil\MenuBuilderUi\Domain\Enum\Move;
use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\Exception\MenuBuilderException;
use Phil\MenuBuilderUi\Domain\Exception\MenuConflict;
use Phil\MenuBuilderUi\Domain\ValueObject\EntryPlace;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The list of the menus and the editor of one. The editor is a plain form that holds the whole menu: each of its
 * buttons works without JavaScript, by drawing the page again, and nothing is public before the one that saves.
 */
final readonly class MenuBuilderController
{
    public const string INDEX_ROUTE = 'phil_menu_builder_ui_index';

    public const string EDIT_ROUTE = 'phil_menu_builder_ui_edit';

    public const string RESET_ROUTE = 'phil_menu_builder_ui_reset';

    /** The name of a menu, as a route requirement. */
    public const string MENU = '[A-Za-z0-9][A-Za-z0-9_.\-]{0,99}';

    public const string TOKEN_ID = 'phil_menu_builder_ui';

    /** What the page reports after a redirect, by the `done` of its URL. */
    private const array OUTCOMES = ['saved', 'reset'];

    /**
     * @param list<string> $locales the languages of the labels
     * @param int          $choices how many destinations are listed at once
     */
    public function __construct(
        private MenuEditor $editor,
        private Destinations $destinations,
        private OutlineItems $items,
        private MenuAccess $access,
        private CsrfTokenManagerInterface $tokens,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private array $locales,
        private int $choices,
        private string $layout = '@PhilMenuBuilderUi/layout.html.twig',
    ) {
    }

    public function index(): Response
    {
        $declared = $this->editor->menus();
        $menus = array_filter($declared, $this->access->canEdit(...));

        if ([] === $menus && [] !== $declared) {
            throw new AccessDeniedException('This user edits no menu.');
        }

        return $this->page('@PhilMenuBuilderUi/index.html.twig', ['menus' => $menus]);
    }

    public function edit(Request $request, string $menu): Response
    {
        $edited = $this->found($menu);

        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->opened($request, $edited);
        }

        $this->assertSentFromHere($request);

        try {
            $form = OutlineForm::submitted($request, $edited->maxLevels, $this->locales);
        } catch (InvalidOutline $invalidOutline) {
            return $this->opened($request, $edited, $invalidOutline, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ('save' === $form->action) {
            return $this->save($request, $edited, $form);
        }

        try {
            [$outline, $status] = $this->changed($request, $edited, $form);
        } catch (InvalidOutline $invalidOutline) {
            return $this->editPage($request, $edited, $form->outline, $form->revision, $form, error: $invalidOutline, code: Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->editPage($request, $edited, $outline, $form->revision, $form, $status);
    }

    public function reset(Request $request, string $menu): Response
    {
        $edited = $this->found($menu);
        $this->assertSentFromHere($request);

        try {
            $this->editor->reset($edited, OutlineForm::revision($request));
        } catch (MenuConflict $menuConflict) {
            return $this->opened($request, $edited, $menuConflict, Response::HTTP_CONFLICT);
        }

        return $this->back($edited, 'reset');
    }

    private function save(Request $request, StoredMenu $menu, OutlineForm $form): Response
    {
        try {
            $this->editor->save($menu, $form->outline, $form->revision);
        } catch (MenuBuilderException $menuBuilderException) {
            // The revision stays the one the page was opened at: another try does not make a conflict disappear.
            return $this->editPage($request, $menu, $form->outline, $form->revision, $form, error: $menuBuilderException, code: $menuBuilderException instanceof MenuConflict ? Response::HTTP_CONFLICT : Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->back($menu, 'saved');
    }

    /**
     * The outline after the button pressed, and what to say of it.
     *
     * @return array{MenuOutline, EditorStatus|null}
     */
    private function changed(Request $request, StoredMenu $menu, OutlineForm $form): array
    {
        $outline = $form->outline;
        $move = Move::tryFrom($form->action);

        if ($move instanceof Move) {
            $moved = $outline->move($form->target, $move, $menu->maxLevels);

            return [$moved, EditorStatus::moved($outline, $moved, $form->target, $form->action, $request->getLocale(), $this->locales)];
        }

        if ('remove' === $form->action) {
            $entry = $outline->find($form->target);

            if (!$entry instanceof OutlineEntry) {
                return [$outline, null];
            }

            $label = $entry->label($request->getLocale(), $this->locales);

            return [$outline->without($form->target), new EditorStatus('status.removed', ['%label%' => $label], 'list')];
        }

        if ('add' === $form->action) {
            if (null === $form->newDestination && '' === $form->newLabel) {
                return [$outline, new EditorStatus('status.nothing_to_add', focus: 'add')];
            }

            $entry = $this->editor->newEntry($form->newDestination, $form->newLabel);

            return [$outline->with($entry), new EditorStatus('status.added', ['%label%' => $entry->label($request->getLocale(), $this->locales)], 'label:'.$entry->key)];
        }

        return [$outline, 'search' === $form->action ? new EditorStatus('status.searched', focus: 'add') : new EditorStatus('status.previewed', focus: 'preview')];
    }

    /**
     * The menu as it is stored.
     */
    private function opened(Request $request, StoredMenu $menu, ?MenuBuilderException $error = null, int $code = Response::HTTP_OK): Response
    {
        $draft = $this->editor->open($menu);
        $done = $request->isMethod(Request::METHOD_GET) ? $request->query->getString('done') : '';

        return $this->editPage($request, $menu, $draft->outline, $draft->revision, null, \in_array($done, self::OUTCOMES, true) ? new EditorStatus('done.'.$done) : null, $error, $code, [
            'is_stored' => $draft->isStored,
            'is_unreadable' => $draft->isUnreadable,
        ]);
    }

    /**
     * @param array<string, bool> $context
     */
    private function editPage(Request $request, StoredMenu $menu, MenuOutline $outline, int $revision, ?OutlineForm $form, ?EditorStatus $status = null, ?MenuBuilderException $error = null, int $code = Response::HTTP_OK, array $context = []): Response
    {
        $locale = $request->getLocale();
        $previews = [];
        $languages = [];
        // What was about to be added stays in its fields until it is.
        $pending = 'status.added' === $status?->translationKey ? null : $form;

        foreach ($this->locales as $language) {
            $previews[$language] = $this->items->of($outline, $language);
            $languages[$language] = (string) Locale::getDisplayName($language, $locale);
        }

        return $this->page('@PhilMenuBuilderUi/edit.html.twig', [
            'is_stored' => true,
            'is_unreadable' => false,
            ...$context,
            'menu' => $menu,
            'entries' => $this->rows($outline, $menu->maxLevels, $form instanceof OutlineForm),
            'known' => $this->destinations->find($outline->destinations(), $locale),
            'choices' => $this->destinations->offer($form->search ?? '', $locale, $this->choices),
            'search' => $form->search ?? '',
            'new_destination' => $pending?->newDestination,
            'new_label' => $pending->newLabel ?? '',
            'revision' => $revision,
            'has_changes' => $form instanceof OutlineForm,
            'languages' => $languages,
            'previews' => $previews,
            'status' => $status,
            'error' => $error,
            'too_long' => OutlineForm::isTooLong($outline, \count($this->locales)),
            'last_field' => OutlineForm::LAST_FIELD,
            'max_label' => OutlineEntry::MAX_LABEL,
            'token' => $this->tokens->getToken(self::TOKEN_ID)->getValue(),
        ], $code);
    }

    /**
     * Each entry with its place, the moves it cannot make and what is wrong in it; a menu just opened is not blamed for
     * its missing labels.
     *
     * @return list<array{entry: OutlineEntry, place: EntryPlace|null, stuck: array<int, string>, problems: array<string, string>}>
     */
    private function rows(MenuOutline $outline, int $maxLevels, bool $isEdited): array
    {
        $problems = [];

        foreach ($this->editor->problems($outline) as $problem) {
            if ($isEdited || 'destination' === $problem->field) {
                $problems[$problem->entry][$problem->field] = $problem->translationKey;
            }
        }

        return array_map(static fn (OutlineEntry $entry): array => [
            'entry' => $entry,
            'place' => $outline->place($entry->key),
            'stuck' => array_map(
                static fn (Move $move): string => $move->value,
                array_filter(Move::cases(), static fn (Move $move): bool => $outline === $outline->move($entry->key, $move, $maxLevels)),
            ),
            'problems' => $problems[$entry->key] ?? [],
        ], $outline->entries);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function page(string $template, array $context, int $code = Response::HTTP_OK): Response
    {
        $response = new Response($this->twig->render($template, [...$context, 'layout' => $this->layout, 'locales' => $this->locales]), $code);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }

    private function back(StoredMenu $menu, string $done): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate(self::EDIT_ROUTE, ['menu' => $menu->name(), 'done' => $done]), Response::HTTP_SEE_OTHER);
    }

    private function found(string $name): StoredMenu
    {
        $menu = $this->editor->menu($name) ?? throw new NotFoundHttpException('There is no such menu to edit.');

        return $this->access->canEdit($menu) ? $menu : throw new AccessDeniedException('This user may not edit the menu.');
    }

    private function assertSentFromHere(Request $request): void
    {
        if (!$this->tokens->isTokenValid(new CsrfToken(self::TOKEN_ID, $request->request->getString('_token')))) {
            throw new AccessDeniedHttpException('The form was not posted from this site, or its session ended.');
        }
    }
}
