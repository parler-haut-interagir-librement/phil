<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Http;

use Phil\EditorialCalendarBundle\Application\Contract\CalendarAccess;
use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Phil\EditorialCalendarBundle\Application\LocalTime;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The page where an account asks for its secret address, or revokes it. The address is shown once, in the answer to the
 * form: no address of the site and no history holds it.
 */
final readonly class FeedController
{
    public function __construct(
        private PageKit $kit,
        private EditorialFeeds $feeds,
        private CalendarAccess $access,
        private LocalTime $time,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $this->kit->open();
        $person = $this->access->person();

        if (null === $person || !$this->feeds->isEnabled()) {
            throw new NotFoundHttpException();
        }

        $address = null;

        if ($request->isMethod('POST')) {
            try {
                $this->kit->check($request);

                switch ($request->request->getString('action')) {
                    case 'issue':
                        $address = $this->kit->absolute('phil_editorial_feed_file', ['secret' => $this->feeds->issue($person)]);
                        break;
                    case 'revoke':
                        $this->feeds->revoke($person);

                        return $this->kit->redirect('phil_editorial_feed', ['done' => 'revoke']);
                    default:
                        throw new BadRequestHttpException();
                }
            } catch (InputRefused $refused) {
                return $this->page($person, null, false, $refused);
            }
        }

        return $this->page($person, $address, 'revoke' === $request->query->getString('done') && null === $address);
    }

    private function page(string $person, ?string $address, bool $revoked, ?InputRefused $refused = null): Response
    {
        return $this->kit->page('feed', [
            'address' => $address,
            'issued_at' => $this->feeds->issuedAt($person),
            'followed' => $this->access->mayFollow($person),
            'revoked' => $revoked,
            'zone' => $this->time->zone->getName(),
        ], $refused);
    }
}
