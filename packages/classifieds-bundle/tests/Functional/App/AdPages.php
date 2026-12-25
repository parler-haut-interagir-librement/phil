<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Functional\App;

use Phil\ClassifiedsBundle\Application\AdBoard;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * The pages an application writes on the templates of the bundle; `?as=` stands for the member signed in.
 */
final readonly class AdPages
{
    public function __construct(
        private AdBoard $board,
        private Environment $twig,
    ) {
    }

    public function list(Request $request): Response
    {
        $page = $this->board->search($this->board->read($request->query->all()), $this->viewer($request));

        return new Response($this->twig->render('list.html.twig', ['page' => $page, 'category' => $request->query->getString('category')]));
    }

    public function show(string $id, Request $request): Response
    {
        $viewer = $this->viewer($request);

        try {
            $ad = $this->board->show(ListingId::of($id), $viewer);
        } catch (UnknownAd $unknownAd) {
            throw new NotFoundHttpException(message: $unknownAd->getMessage(), previous: $unknownAd);
        }

        return new Response($this->twig->render('ad.html.twig', ['ad' => $ad, 'location' => $this->board->location($ad, $viewer)]));
    }

    private function viewer(Request $request): ?MemberId
    {
        $member = $request->query->getString('as');

        return '' === $member ? null : MemberId::of($member);
    }
}
