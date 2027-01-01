<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Http;

use LogicException;
use Phil\GroupsBundle\Application\GroupPage;
use Phil\GroupsBundle\Application\GroupPages;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Exception\ActionNotAllowed;
use Phil\GroupsBundle\Domain\Exception\GroupNotFound;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Exception\LastOrganizer;
use Phil\GroupsBundle\Domain\Exception\MembershipRefused;
use Phil\GroupsBundle\Domain\Exception\SlugTaken;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\GroupsBundle\Domain\Model\Group;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Twig\Environment;

/**
 * The pages of the groups: the directory, the page of a group, the form that creates or revises one, and the forms
 * that join, leave and approve a request.
 *
 * Anyone reads the directory and the pages, as `GroupPages` lets them: a secret group is not found by an outsider.
 * Every form needs a signed-in member — `AccessDeniedException` sends anyone else to the firewall's sign-in — and its
 * CSRF token. A refused form shows again with what was typed and the rule each field breaks (`422`); a permission
 * refused shows a page of its own, saying who may act and what to do (`403`); a change the membership does not allow
 * shows the page of the group with the reason (`409`). Each answer is `no-store`: it carries the reader's role.
 *
 * The member is the identifier of the signed-in user, which must be the stable identifier the groups keep, never an
 * email address.
 */
final readonly class GroupsController
{
    public const string DIRECTORY_ROUTE = 'phil_groups_directory';

    public const string GROUP_ROUTE = 'phil_groups_group';

    public const string CREATE_ROUTE = 'phil_groups_create';

    public const string EDIT_ROUTE = 'phil_groups_edit';

    public const string JOIN_ROUTE = 'phil_groups_join';

    public const string LEAVE_ROUTE = 'phil_groups_leave';

    public const string APPROVE_ROUTE = 'phil_groups_approve';

    public const int PER_PAGE = 50;

    /** The highest page of the directory read: beyond it, the last one. */
    public const int MAX_PAGE = 10_000;

    public const string FORM_CSRF = 'phil_groups_form';

    /** The CSRF token of an action on one group is that of the action followed by the group's identifier. */
    public const string JOIN_CSRF = 'phil_groups_join_';

    public const string LEAVE_CSRF = 'phil_groups_leave_';

    public const string APPROVE_CSRF = 'phil_groups_approve_';

    public function __construct(
        private Groups $groups,
        private GroupPages $pages,
        private Environment $twig,
        private TokenStorageInterface $tokenStorage,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urls,
        private string $layout,
    ) {
    }

    public function directory(Request $request): Response
    {
        $page = max(1, min(self::MAX_PAGE, $request->query->getInt('page')));
        // One row more than a page tells whether a next page exists.
        $groups = $this->pages->directory(self::PER_PAGE + 1, ($page - 1) * self::PER_PAGE);

        return $this->render('directory', [
            'groups' => \array_slice($groups, 0, self::PER_PAGE),
            'group_route' => self::GROUP_ROUTE,
            'previous_url' => $page > 1 ? $this->urls->generate(self::DIRECTORY_ROUTE, ['page' => $page - 1]) : null,
            'next_url' => \count($groups) > self::PER_PAGE ? $this->urls->generate(self::DIRECTORY_ROUTE, ['page' => $page + 1]) : null,
            'create_url' => $this->urls->generate(self::CREATE_ROUTE),
        ]);
    }

    /**
     * @throws NotFoundHttpException when no group goes by the slug, or the reader may not know it exists
     */
    public function group(string $slug): Response
    {
        $viewer = $this->viewer();

        return $this->groupPage($this->page($slug, $viewer), $viewer);
    }

    /**
     * @throws AccessDeniedException when no member is signed in
     */
    public function create(Request $request): Response
    {
        $member = $this->member();

        if (!$request->isMethod('POST')) {
            return $this->form(new GroupForm(), null);
        }

        $form = $this->submitted($request);

        if (!$form->isValid()) {
            return $this->form($form, null);
        }

        try {
            $group = $this->groups->create($member, $form->slug, $form->name, $form->description, $form->visibility(), $form->joinPolicy());
        } catch (ActionNotAllowed $actionNotAllowed) {
            return $this->refused('refused.create', $actionNotAllowed->shown ?? $actionNotAllowed->getMessage());
        } catch (SlugTaken) {
            return $this->form($form->withError('slug', new FormError('form.error.slug_taken')), null);
        }

        return $this->redirect($group);
    }

    /**
     * @throws AccessDeniedException when no member is signed in
     * @throws NotFoundHttpException when the reader may not know the group exists
     */
    public function edit(Request $request, string $slug): Response
    {
        $member = $this->member();
        $group = $this->page($slug, $member)->group;

        if (GroupRole::Organizer !== $this->groups->roleOf($group->id(), $member)) {
            return $this->refused('refused.edit');
        }

        if (!$request->isMethod('POST')) {
            return $this->form(GroupForm::of($group), $group);
        }

        $form = $this->submitted($request);

        if (!$form->isValid()) {
            return $this->form($form, $group);
        }

        try {
            $group = $this->groups->revise($group->id(), $member, $form->slug, $form->name, $form->description, $form->visibility(), $form->joinPolicy());
        } catch (SlugTaken) {
            return $this->form($form->withError('slug', new FormError('form.error.slug_taken')), $group);
        }

        return $this->redirect($group);
    }

    /**
     * Joins the group, asks to, or accepts an invitation.
     *
     * @throws AccessDeniedException     when no member is signed in
     * @throws AccessDeniedHttpException when the CSRF token does not match
     * @throws NotFoundHttpException     when the reader may not know the group exists
     */
    public function join(Request $request, string $slug): Response
    {
        $member = $this->member();
        $page = $this->page($slug, $member);
        $this->checkToken($request, self::JOIN_CSRF.$page->group->id());

        try {
            $this->groups->join($page->group->id(), $member);
        } catch (MembershipRefused) {
            return $this->groupPage($page, $member, $page->role() instanceof GroupRole ? 'error.already_member' : 'error.invitation_only');
        }

        return $this->redirect($page->group);
    }

    /**
     * Leaves the group, withdraws a request or declines an invitation.
     *
     * @throws AccessDeniedException     when no member is signed in
     * @throws AccessDeniedHttpException when the CSRF token does not match
     * @throws NotFoundHttpException     when the reader may not know the group exists
     */
    public function leave(Request $request, string $slug): Response
    {
        $member = $this->member();
        $page = $this->page($slug, $member);
        $this->checkToken($request, self::LEAVE_CSRF.$page->group->id());

        try {
            $this->groups->leave($page->group->id(), $member);
        } catch (LastOrganizer) {
            return $this->groupPage($page, $member, 'error.last_organizer');
        } catch (MembershipRefused) {
            return $this->groupPage($page, $member, 'error.not_member');
        }

        return $this->redirect($page->group);
    }

    /**
     * Approves the request of the member the form names.
     *
     * @throws AccessDeniedException     when no member is signed in
     * @throws AccessDeniedHttpException when the CSRF token does not match
     * @throws NotFoundHttpException     when the reader may not know the group exists
     */
    public function approve(Request $request, string $slug): Response
    {
        $member = $this->member();
        $page = $this->page($slug, $member);
        $this->checkToken($request, self::APPROVE_CSRF.$page->group->id());

        try {
            $this->groups->approve($page->group->id(), $member, $request->request->getString('member'));
        } catch (ActionNotAllowed) {
            return $this->refused('refused.approve');
        } catch (InvalidGroup|MembershipRefused) {
            return $this->groupPage($page, $member, 'error.no_request');
        }

        return $this->redirect($page->group);
    }

    private function page(string $slug, ?string $viewer): GroupPage
    {
        try {
            return $this->pages->page($slug, $viewer);
        } catch (GroupNotFound|InvalidGroup $notFound) {
            throw new NotFoundHttpException(\sprintf('There is no group "%s".', $slug), $notFound);
        }
    }

    /**
     * The page of a group, with the message of the `phil_groups` domain that says why a change of membership was
     * refused, when one was.
     */
    private function groupPage(GroupPage $page, ?string $viewer, ?string $error = null): Response
    {
        $group = $page->group;

        return $this->render('page', [
            'page' => $page,
            'members' => $page->contentVisible ? $this->pages->members($group->id(), $viewer) : [],
            'requests' => null === $viewer ? [] : $this->pages->requests($group->id(), $viewer),
            'error' => $error,
            'edit_url' => GroupRole::Organizer === $page->role() ? $this->urls->generate(self::EDIT_ROUTE, ['slug' => $group->slug()]) : null,
            'join_url' => $this->urls->generate(self::JOIN_ROUTE, ['slug' => $group->slug()]),
            'leave_url' => $this->urls->generate(self::LEAVE_ROUTE, ['slug' => $group->slug()]),
            'approve_url' => $this->urls->generate(self::APPROVE_ROUTE, ['slug' => $group->slug()]),
            'tokens' => null === $viewer ? [] : [
                'join' => $this->token(self::JOIN_CSRF.$group->id()),
                'leave' => $this->token(self::LEAVE_CSRF.$group->id()),
                'approve' => $this->token(self::APPROVE_CSRF.$group->id()),
            ],
        ], null === $error ? Response::HTTP_OK : Response::HTTP_CONFLICT);
    }

    private function form(GroupForm $form, ?Group $group): Response
    {
        return $this->render('form', [
            'form' => $form,
            'group' => $group,
            'action' => $group instanceof Group ? $this->urls->generate(self::EDIT_ROUTE, ['slug' => $group->slug()]) : $this->urls->generate(self::CREATE_ROUTE),
            'cancel_url' => $group instanceof Group ? $this->urls->generate(self::GROUP_ROUTE, ['slug' => $group->slug()]) : $this->urls->generate(self::DIRECTORY_ROUTE),
            'token' => $this->token(self::FORM_CSRF),
        ], $form->isValid() ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * The form as posted; an expired token keeps what was typed and asks to send it again.
     */
    private function submitted(Request $request): GroupForm
    {
        $form = GroupForm::submitted($request);

        if (!$this->csrf->isTokenValid(new CsrfToken(self::FORM_CSRF, $request->request->getString('_token')))) {
            return $form->withError('_form', new FormError('form.error.expired'));
        }

        return $form;
    }

    /**
     * The page that says the person may not do this, who may, and the reason the policy gave when there is one.
     */
    private function refused(string $message, string|TranslatableInterface|null $reason = null): Response
    {
        return $this->render('refused', [
            'message' => $message,
            'reason' => $reason,
            'back_url' => $this->urls->generate(self::DIRECTORY_ROUTE),
        ], Response::HTTP_FORBIDDEN);
    }

    private function redirect(Group $group): RedirectResponse
    {
        $response = new RedirectResponse($this->urls->generate(self::GROUP_ROUTE, ['slug' => $group->slug()]), Response::HTTP_SEE_OTHER);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function checkToken(Request $request, string $id): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken($id, $request->request->getString('_token')))) {
            throw new AccessDeniedHttpException('The form has expired: reload the page and try again.');
        }
    }

    private function token(string $id): string
    {
        return $this->csrf->getToken($id)->getValue();
    }

    /**
     * @throws AccessDeniedException when no member is signed in, so that the firewall asks them to
     */
    private function member(): string
    {
        return $this->viewer() ?? throw new AccessDeniedException('Sign in to take part in the groups.');
    }

    private function viewer(): ?string
    {
        $user = $this->tokenStorage->getToken()?->getUser();

        if (!$user instanceof UserInterface) {
            return null;
        }

        try {
            return Identifier::member($user->getUserIdentifier());
        } catch (InvalidGroup $invalidGroup) {
            throw new LogicException('The groups need the user identifier to be a stable member identifier, never an email address.', previous: $invalidGroup);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, int $status = Response::HTTP_OK): Response
    {
        $response = new Response($this->twig->render('@PhilGroups/'.$template.'.html.twig', ['layout' => $this->layout, ...$context]), $status);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
