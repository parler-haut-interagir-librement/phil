<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Infrastructure\Http;

use DateTimeInterface;
use Phil\MembershipBundle\Application\Standing;
use Phil\MembershipBundle\Domain\Membership\CardCheck;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * What the QR code of a member card opens: the membership's status, level and end, as JSON, and nothing about the
 * member. An unknown code answers 404, the same as a malformed one.
 */
final readonly class CardController
{
    public const string ROUTE = 'phil_membership_card';

    public function __construct(
        private Standing $standing,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(string $code): JsonResponse
    {
        $check = $this->standing->checkCard($code, $this->clock->now());
        $response = $check instanceof CardCheck
            ? new JsonResponse([
                'status' => $check->status->value,
                'in_good_standing' => $check->status->inGoodStanding(),
                'level' => $check->level,
                'valid_until' => $check->validUntil?->format(DateTimeInterface::ATOM),
            ])
            : new JsonResponse(['status' => 'unknown'], JsonResponse::HTTP_NOT_FOUND);

        // A card's address is a bearer token: kept out of caches and search engines.
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
