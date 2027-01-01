<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Http;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Contract\ConversionLosses;
use Phil\ContentBundle\Application\Contract\PublicationSchedule;
use Phil\ContentBundle\Application\Editing\ChangedFields;
use Phil\ContentBundle\Application\Editing\WorkingCopies;
use Phil\ContentBundle\Application\Exception\PublicationLosesContent;
use Phil\ContentBundle\Application\Publication\ContentArchive;
use Phil\ContentBundle\Application\Publication\ConversionLoss;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\Exception\ContentNotFound;
use Phil\ContentBundle\Domain\Exception\DraftChanged;
use Phil\ContentBundle\Domain\Exception\InvalidContent;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Security\ContentPermission;
use Phil\Ddd\Exception\DomainError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The administration of the contents, reached from an EasyAdmin back office (`ContentAdmin::menuItems()`): every page
 * goes through the bundle's application services — `ContentManager`, `WorkingCopies`, `PublicationSchedule` —, so the
 * administration publishes, refuses and dispatches exactly as the console and PHP do.
 *
 * - **The list** shows each kind of `phil_content.roots` with its contents and, per locale, the place of the draft,
 *   its version and the version readers are served.
 * - **The editing page** of one content in one locale edits the draft's fields — those its capabilities give —,
 *   publishes it, takes it offline, discards its pending changes, schedules its publication when a schedule is
 *   installed, keeps and applies named drafts, and restores the author's autosave. A publication that loses content
 *   is refused with the list of what it loses, until the editor ticks « accept the losses ». Its forms carry the
 *   revision of the draft they show: when someone else changed it meanwhile, nothing is written, and the page keeps what
 *   was typed beside what the draft says now.
 * - **The autosave** endpoint keeps what the editing form holds for its author alone; the page's Stimulus controller
 *   posts it once the typing stops.
 *
 * - **The history** lists the publications of one content in one locale, and compares two of them field by field.
 *
 * Every page asks the role `phil_content.admin.role`, then the right of `phil_content.permissions` (`ContentPermission`)
 * of what it shows or does; every form carries a CSRF token. The pages extend `phil_content.admin.layout`, which the
 * application points to a template of its back office.
 */
final readonly class ContentAdminController
{
    public const string LIST_ROUTE = 'phil_content_admin_list';

    public const string CREATE_ROUTE = 'phil_content_admin_create';

    public const string EDIT_ROUTE = 'phil_content_admin_edit';

    public const string AUTOSAVE_ROUTE = 'phil_content_admin_autosave';

    public const string HISTORY_ROUTE = 'phil_content_admin_history';

    public const string CSRF_TOKEN_ID = 'phil_content_admin';

    public const string MOMENT_FORMAT = LocalMoment::FORMAT;

    /**
     * The text fields of the editing form, in their order, each shown when the draft has the key.
     */
    public const array TEXT_FIELDS = ['templateKey', 'slug', 'excerptTitle', 'excerptDescription', 'seoTitle', 'seoDescription', 'seoCanonicalUrl', 'bodyFormat', 'bodySource'];

    /**
     * The yes-or-no fields of the editing form, each shown when the draft has the key.
     */
    public const array FLAG_FIELDS = ['seoNoIndex', 'seoNoFollow', 'seoHideInSitemap'];

    /**
     * The rights each action of the editing page asks; publishing saves the form first.
     *
     * @var array<string, list<ContentPermission>>
     */
    private const array RIGHTS = [
        'save' => [ContentPermission::Save],
        'publish' => [ContentPermission::Save, ContentPermission::Publish],
        'unpublish' => [ContentPermission::Publish],
        'remove_draft' => [ContentPermission::Save],
        'schedule' => [ContentPermission::Publish],
        'cancel_schedule' => [ContentPermission::Publish],
        'save_named' => [ContentPermission::Save],
        'apply_named' => [ContentPermission::Save],
        'delete_named' => [ContentPermission::Save],
        'apply_autosave' => [ContentPermission::Save],
        'discard_autosave' => [ContentPermission::Save],
        'delete' => [ContentPermission::Delete],
    ];

    /**
     * @param list<string> $resourceKeys the kinds of `phil_content.roots`
     */
    public function __construct(
        private ContentManager $contents,
        private WorkingCopies $copies,
        private AuthorizationCheckerInterface $authorizationChecker,
        private TokenStorageInterface $tokens,
        private CsrfTokenManagerInterface $csrfTokens,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private array $resourceKeys,
        private string $role,
        private string $layout,
        private string $timezone = 'UTC',
        private ?ConversionLosses $losses = null,
        private ?PublicationSchedule $schedule = null,
        private ?ContentArchive $history = null,
    ) {
    }

    public function list(): Response
    {
        $this->denyUnlessGranted();
        $kinds = [];

        $creatable = [];

        foreach ($this->resourceKeys as $resourceKey) {
            if (!$this->isGranted(ContentPermission::View, $resourceKey)) {
                continue;
            }

            $visible = array_filter($this->contents->list($resourceKey), fn (ContentReference $reference): bool => $this->isGranted(ContentPermission::View, $reference));
            $kinds[$resourceKey] = array_map(fn (ContentReference $reference): array => ['reference' => $reference, 'statuses' => $this->contents->status($reference)], array_values($visible));
            $creatable[$resourceKey] = $this->isGranted(ContentPermission::Create, $resourceKey);
        }

        return $this->render('list', ['kinds' => $kinds, 'creatable' => $creatable]);
    }

    public function create(Request $request, string $resourceKey): Response
    {
        $this->denyUnlessGranted();

        if (!\in_array($resourceKey, $this->resourceKeys, true)) {
            throw new NotFoundHttpException(\sprintf('"%s" is not a kind of content.', $resourceKey));
        }

        $this->denyUnless([ContentPermission::Create], $resourceKey);

        $locale = $request->request->getString('locale');
        $slug = trim($request->request->getString('slug'));

        if (!$request->isMethod('POST')) {
            return $this->render('create', ['resource_key' => $resourceKey, 'locale' => $locale, 'slug' => $slug, 'error' => null], form: true);
        }

        $this->guardForm($request);

        try {
            $reference = $this->contents->create($resourceKey, $locale, '' === $slug ? [] : ['slug' => $slug]);
        } catch (DomainError $domainError) {
            return $this->render('create', ['resource_key' => $resourceKey, 'locale' => $locale, 'slug' => $slug, 'error' => $domainError->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY, true);
        }

        return $this->seeOther(self::EDIT_ROUTE, ['reference' => $reference->toString(), 'locale' => $locale]);
    }

    public function edit(Request $request, string $reference, string $locale): Response
    {
        $this->denyUnlessGranted();
        $content = $this->reference($reference);
        $this->denyUnless([ContentPermission::View], $content);

        if (!$request->isMethod('POST')) {
            return $this->page($content, $locale, null, null, $request->query->getString('done'));
        }

        $this->guardForm($request);
        $action = $request->request->getString('action', 'save');
        $this->denyUnless(self::RIGHTS[$action] ?? [], $content);

        if ('delete' === $action) {
            try {
                $this->contents->delete($content);
            } catch (DomainError $domainError) {
                return $this->page($content, $locale, null, $domainError, null, Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return $this->seeOther(self::LIST_ROUTE, []);
        }

        $data = $this->submitted($request);
        // A form without its revision is refused as one that is out of date.
        $revision = $request->request->getString('revision');

        try {
            $done = $this->apply($action, $content, $locale, $data, $revision, $request);
        } catch (DomainError $domainError) {
            return $this->page($content, $locale, $data, $domainError, null, Response::HTTP_UNPROCESSABLE_ENTITY, $revision);
        }

        return $this->seeOther(self::EDIT_ROUTE, ['reference' => $content->toString(), 'locale' => $locale, 'done' => $done]);
    }

    /**
     * Keeps the editing form of the author at work as their autosave: answered 204, or 422 with the reason.
     */
    public function autosave(Request $request, string $reference, string $locale): Response
    {
        $this->denyUnlessGranted();
        $this->guardForm($request);
        $content = $this->reference($reference);
        $this->denyUnless([ContentPermission::View, ContentPermission::Save], $content);

        try {
            $this->copies->autosave($content, $locale, $this->author(), $this->submitted($request));
        } catch (DomainError $domainError) {
            return new Response($domainError->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }

        return new Response(null, Response::HTTP_NO_CONTENT, ['Cache-Control' => 'no-store']);
    }

    /**
     * The publications of one content in one locale, the latest first; with `from` and `to` in the query, the fields
     * that differ between those two versions. Only for the holders of the right `history`: a version that was replaced
     * keeps what the content said then, which its current readers may no longer be meant to read.
     */
    public function history(Request $request, string $reference, string $locale): Response
    {
        $this->denyUnlessGranted();
        $content = $this->reference($reference);
        $this->denyUnless([ContentPermission::View, ContentPermission::History], $content);
        $from = $request->query->getInt('from');
        $to = $request->query->getInt('to');

        try {
            $served = $this->contents->servedLocale($locale);
            $versions = $this->archive()->history($content, $served);
            $changes = $from > 0 && $to > 0 ? $this->archive()->compare($content, $served, $from, $to) : null;
        } catch (DomainError $domainError) {
            throw new NotFoundHttpException($domainError->getMessage(), $domainError);
        }

        return $this->render('history', [
            'reference' => $content,
            'locale' => $served->value,
            'versions' => $versions,
            'from' => $from,
            'to' => $to,
            'changes' => $changes,
            'timezone' => $this->timezone,
        ]);
    }

    /**
     * Does what the button pressed asks, and names what was done.
     *
     * @param array<string, mixed> $data
     *
     * @throws DomainError
     */
    private function apply(string $action, ContentReference $content, string $locale, array $data, string $revision, Request $request): string
    {
        $author = $this->author();
        $name = trim($request->request->getString('name'));

        switch ($action) {
            case 'save':
                $this->contents->edit($content, $locale, ChangedFields::of($data, $this->draft($content, $locale)), $revision);
                $this->copies->discardAutosave($content, $locale, $author);

                return 'saved';
            case 'publish':
                $this->contents->editAndPublish($content, $locale, ChangedFields::of($data, $this->draft($content, $locale)), '1' === $request->request->getString('accept_losses'), $revision);
                $this->copies->discardAutosave($content, $locale, $author);

                return 'published';
            case 'unpublish':
                $this->contents->unpublish($content, $locale);

                return 'unpublished';
            case 'remove_draft':
                $this->contents->removeDraft($content, $locale, $revision);

                return 'draft_removed';
            case 'schedule':
                $this->scheduled()->schedule(Publication::of($content, $locale)->approving($revision), $request->request->getString('transition'), $this->moment($request->request->getString('at')));

                return 'scheduled';
            case 'cancel_schedule':
                $this->scheduled()->cancel(Publication::of($content, $locale));

                return 'schedule_cancelled';
            case 'save_named':
                $this->copies->saveNamed($content, $locale, $name, $author, $data);

                return 'named_saved';
            case 'apply_named':
                $this->copies->applyNamed($content, $locale, $name, $revision);

                return 'named_applied';
            case 'delete_named':
                $this->copies->deleteNamed($content, $locale, $name);

                return 'named_deleted';
            case 'apply_autosave':
                $this->copies->applyAutosave($content, $locale, $author, $revision);

                return 'autosave_applied';
            case 'discard_autosave':
                $this->copies->discardAutosave($content, $locale, $author);

                return 'autosave_discarded';
            default:
                throw new BadRequestHttpException(\sprintf('"%s" is not an action of the editing page.', mb_substr($action, 0, 40)));
        }
    }

    /**
     * The editing page: the draft, or what was submitted when it was refused, with the reason.
     *
     * A refused form keeps the revision it was made from, so that a change made meanwhile is still noticed the next
     * time; once its author is warned of that change, it takes the revision of the draft shown beside it.
     *
     * @param array<string, mixed>|null $submitted
     */
    private function page(ContentReference $content, string $locale, ?array $submitted, ?DomainError $error, ?string $done, int $status = Response::HTTP_OK, ?string $revision = null): Response
    {
        $stale = $error instanceof DraftChanged;

        try {
            $current = $this->contents->draftRevision($content, $locale);
        } catch (DomainError $domainError) {
            throw new NotFoundHttpException($domainError->getMessage(), $domainError);
        }

        $draft = $this->draft($content, $locale);
        $values = [...$draft, ...$submitted ?? []];
        $source = $values['bodySource'] ?? null;
        $format = $values['bodyFormat'] ?? null;
        [$losses, $refusal] = $this->conversionOf($source, $format);

        return $this->render('edit', [
            'reference' => $content,
            'locale' => $locale,
            'statuses' => $this->contents->status($content),
            'values' => $values,
            'text_fields' => array_values(array_filter(self::TEXT_FIELDS, static fn (string $field): bool => \array_key_exists($field, $draft))),
            'flag_fields' => array_values(array_filter(self::FLAG_FIELDS, static fn (string $field): bool => \array_key_exists($field, $draft))),
            'losses' => $error instanceof PublicationLosesContent ? $error->losses : $losses,
            'refusal' => $refusal === $error?->getMessage() ? null : $refusal,
            'error' => $error?->getMessage(),
            'stale' => $stale,
            'current' => $stale ? self::saidOtherwise($draft, $submitted ?? []) : [],
            'revision' => $stale ? $current : $revision ?? $current,
            'done' => '' === $done ? null : $done,
            'named' => $this->copies->named($content, $locale),
            'autosaved' => $this->copies->autosaved($content, $locale, $this->author()),
            'scheduling' => $this->schedule instanceof PublicationSchedule,
            'pending' => $this->schedule?->pending(Publication::of($content, $locale)) ?? [],
            'timezone' => $this->timezone,
            'can' => [
                'save' => $this->isGranted(ContentPermission::Save, $content),
                'publish' => $this->isGranted(ContentPermission::Publish, $content),
                'delete' => $this->isGranted(ContentPermission::Delete, $content),
                'history' => $this->history instanceof ContentArchive && $this->isGranted(ContentPermission::History, $content),
            ],
        ], $status, true);
    }

    /**
     * The draft the page shows, its shared values included; empty when the content has none.
     *
     * @return array<string, mixed>
     *
     * @throws DomainError when the locale is not served
     */
    private function draft(ContentReference $content, string $locale): array
    {
        try {
            return $this->contents->draft($content, $locale);
        } catch (ContentNotFound) {
            return [];
        }
    }

    /**
     * The fields whose draft says something else than what was typed.
     *
     * @param array<string, mixed> $draft
     * @param array<string, mixed> $submitted
     *
     * @return array<string, mixed>
     */
    private static function saidOtherwise(array $draft, array $submitted): array
    {
        $changed = array_intersect_key($draft, ChangedFields::of($submitted, $draft));

        return array_filter($changed, static fn (mixed $value, string $field): bool => $value !== $submitted[$field], \ARRAY_FILTER_USE_BOTH);
    }

    /**
     * What the conversion of the body into UJO would lose, or why it would be refused, shown before publishing.
     *
     * @return array{list<ConversionLoss>, string|null}
     */
    private function conversionOf(mixed $source, mixed $format): array
    {
        if (!$this->losses instanceof ConversionLosses || !\is_string($source) || !\is_string($format) || '' === $source) {
            return [[], null];
        }

        try {
            return [$this->losses->of($source, $format), null];
        } catch (InvalidContent $invalidContent) {
            return [[], $invalidContent->getMessage()];
        }
    }

    /**
     * The fields of the editing form: the text fields as typed, a flag ticked or not; a text field left empty clears.
     *
     * @return array<string, mixed>
     */
    private function submitted(Request $request): array
    {
        $fields = $request->request->all('content');
        $data = [];

        foreach (self::TEXT_FIELDS as $field) {
            if (\array_key_exists($field, $fields) && \is_string($fields[$field])) {
                $value = 'bodySource' === $field ? $fields[$field] : trim($fields[$field]);
                $data[$field] = '' === $value ? null : $value;
            }
        }

        foreach (self::FLAG_FIELDS as $field) {
            if (\array_key_exists($field, $fields)) {
                $data[$field] = '1' === $fields[$field];
            }
        }

        return $data;
    }

    private function archive(): ContentArchive
    {
        return $this->history ?? throw new NotFoundHttpException('The history of the contents is not installed.');
    }

    private function scheduled(): PublicationSchedule
    {
        return $this->schedule ?? throw InvalidContent::because('No schedule is installed: phil/scheduled-transitions-bundle publishes at a set moment.');
    }

    /**
     * @throws InvalidContent
     */
    private function moment(string $moment): DateTimeImmutable
    {
        return LocalMoment::read($moment, new DateTimeZone($this->timezone))
            ?? throw InvalidContent::because(\sprintf('"%s" is not a moment of the form 2026-12-01T08:00.', mb_substr($moment, 0, 40)));
    }

    private function reference(string $reference): ContentReference
    {
        try {
            $content = ContentReference::fromString($reference);
        } catch (InvalidContent $invalidContent) {
            throw new NotFoundHttpException($invalidContent->getMessage(), $invalidContent);
        }

        if (!$this->contents->exists($content)) {
            throw new NotFoundHttpException(\sprintf('The content "%s" does not exist.', $content->toString()));
        }

        return $content;
    }

    /**
     * The person at work, by the identifier of their security token: their autosave is theirs alone.
     */
    private function author(): string
    {
        $identifier = $this->tokens->getToken()?->getUserIdentifier() ?? '';

        if ('' === $identifier) {
            throw new AccessDeniedException('The administration of the contents needs a signed-in user.');
        }

        return $identifier;
    }

    private function denyUnlessGranted(): void
    {
        if (!$this->authorizationChecker->isGranted($this->role)) {
            $exception = new AccessDeniedException();
            $exception->setAttributes([$this->role]);

            throw $exception;
        }
    }

    private function isGranted(ContentPermission $permission, ContentReference|string $subject): bool
    {
        return $this->authorizationChecker->isGranted($permission->value, $subject);
    }

    /**
     * @param list<ContentPermission> $permissions
     */
    private function denyUnless(array $permissions, ContentReference|string $subject): void
    {
        foreach ($permissions as $permission) {
            if (!$this->isGranted($permission, $subject)) {
                $exception = new AccessDeniedException();
                $exception->setAttributes([$permission->value]);
                $exception->setSubject($subject);

                throw $exception;
            }
        }
    }

    private function guardForm(Request $request): void
    {
        if (!$this->csrfTokens->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $request->request->getString('_token')))) {
            throw new BadRequestHttpException('The CSRF token is not valid.');
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, int $status = Response::HTTP_OK, bool $form = false): Response
    {
        $context['layout'] = $this->layout;

        if ($form) {
            $context['csrf_token'] = $this->csrfTokens->getToken(self::CSRF_TOKEN_ID)->getValue();
        }

        return new Response($this->twig->render('@PhilContent/admin/'.$template.'.html.twig', $context), $status, ['Cache-Control' => 'no-store']);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function seeOther(string $route, array $parameters): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate($route, $parameters), Response::HTTP_SEE_OTHER);
    }
}
