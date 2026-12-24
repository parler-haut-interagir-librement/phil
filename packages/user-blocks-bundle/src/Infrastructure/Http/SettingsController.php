<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Http;

use Phil\UserBlocks\Context;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\Exception\RestrictionLimitReached;
use Phil\UserBlocks\Exception\UserBlocksExceptionInterface;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocksBundle\Application\Contract\CurrentMemberInterface;
use Phil\UserBlocksBundle\Application\InstanceBlock;
use Phil\UserBlocksBundle\Application\InstanceBlocks;
use Phil\UserBlocksBundle\Infrastructure\Http\Exception\FilterRefused;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * The member's settings page: the measures they hold, lifted one by one; their keyword filters, added and removed; and
 * the measures of the instance, each one they may lift for themselves and take back. Every change is a form posted to
 * the page, checked against Symfony's CSRF token `phil_user_blocks` and refused when the browser says it came from
 * another site; the page answers with a redirection to itself (303), or again with the error (422).
 */
final readonly class SettingsController
{
    public const string ROUTE = 'phil_user_blocks_settings';

    public const string TOKEN_ID = 'phil_user_blocks';

    public function __construct(
        private UserBlocks $blocks,
        private UserBlocksStoreInterface $members,
        private ClockInterface $clock,
        private CurrentMemberInterface $current,
        private CsrfTokenManagerInterface $tokens,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private string $layout,
        private ?InstanceBlocks $instance = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $member = $this->current->current() ?? throw new AccessDeniedException('Sign in to change your blocks and filters.');
        $error = null;

        if ($request->isMethod('POST')) {
            if ('cross-site' === $request->headers->get('Sec-Fetch-Site') || !$this->tokens->isTokenValid(new CsrfToken(self::TOKEN_ID, $request->request->getString('_token')))) {
                throw new BadRequestHttpException('The form expired: load the page again.');
            }

            try {
                $this->change($member, $request);

                return new RedirectResponse($this->urls->generate(self::ROUTE), Response::HTTP_SEE_OTHER);
            } catch (FilterRefused $refused) {
                $error = ['message' => $refused->getMessage(), 'parameters' => $refused->parameters];
            } catch (RestrictionLimitReached) {
                $error = ['message' => 'error.limit', 'parameters' => ['%max%' => UserBlocks::MAX_FILTERS]];
            } catch (UserBlocksExceptionInterface) {
                $error = ['message' => 'error.refused', 'parameters' => []];
            }
        }

        return new Response($this->twig->render('@PhilUserBlocks/settings.html.twig', [
            'layout' => $this->layout,
            'token' => $this->tokens->getToken(self::TOKEN_ID)->getValue(),
            'restrictions' => $this->own($member),
            'filters' => $this->blocks->filtersOf($member),
            'instance' => $this->instance($member),
            'contexts' => Context::cases(),
            'error' => $error,
            'title' => $request->request->getString('title'),
            'keywords' => $request->request->getString('keywords'),
        ]), null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY, ['Cache-Control' => 'no-store']);
    }

    private function change(string $member, Request $request): void
    {
        match ($request->request->getString('action')) {
            'lift' => $this->blocks->lift($member, $this->target($request)),
            'lift_instance' => $this->instance?->liftFor($member, $this->target($request)),
            'restore_instance' => $this->instance?->restoreFor($member, $this->target($request)),
            'remove_filter' => $this->blocks->removeFilter($member, $request->request->getString('filter')),
            'add_filter' => $this->blocks->addFilter($member, FilterForm::read($request)),
            default => throw new BadRequestHttpException('No such change.'),
        };
    }

    /**
     * Each measure of the instance, and whether the member lifted it.
     *
     * @return list<array{block: InstanceBlock, lifted: bool}>
     */
    private function instance(string $member): array
    {
        $instance = $this->instance;

        if (!$instance instanceof InstanceBlocks) {
            return [];
        }

        return array_map(static fn (InstanceBlock $block): array => ['block' => $block, 'lifted' => $instance->isLiftedBy($member, $block->target)], $instance->all());
    }

    /**
     * The measures the member took and still holds, read from their own store: those of the instance are listed apart.
     *
     * @return array<Restriction>
     */
    private function own(string $member): array
    {
        $now = $this->clock->now();

        return array_filter($this->members->restrictionsOf($member), static fn (Restriction $restriction): bool => $restriction->isActiveAt($now));
    }

    private function target(Request $request): Target
    {
        $kind = TargetKind::tryFrom($request->request->getString('kind')) ?? throw new BadRequestHttpException('No such kind of target.');

        return Target::of($kind, $request->request->getString('target'));
    }
}
