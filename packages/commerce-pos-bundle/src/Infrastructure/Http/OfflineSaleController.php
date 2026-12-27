<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Infrastructure\Http;

use Doctrine\ORM\EntityManagerInterface;
use JsonException;
use Phil\ApiContract\Problem\ProblemDetails;
use Phil\ApiContractBundle\Infrastructure\Http\ProblemDetailsResponse;
use Phil\CommercePosBundle\Application\OfflineSale;
use Phil\CommercePosBundle\Application\OfflineSales;
use Phil\CommercePosBundle\Domain\Exception\OfflineSaleForbidden;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\Ddd\Exception\DomainError;
use Phil\Money\Exception\MoneyException;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Where a register sends what it rang up offline, one sale per request: the application routes `POST` requests to
 * it, behind its own access control, and binds the sale's cashier and session to the signed-in user with an
 * `OfflineSaleGate`. It reads only a body sent as `application/json` — which a cross-site form cannot send without
 * the browser asking first.
 *
 * It answers `201` for a sale imported now, `200` for one already imported into the same session, `403` when the gate
 * refuses it, `409` when the session is closed or unknown or the sale's number is taken, `413` for a body longer than
 * `MAX_BODY`, read to one byte past it and no further, `415` for a body not sent as JSON, and `422` for a sale it
 * cannot import — unreadable, out of bounds, paid by a method the register does not take, or selling what is no
 * longer sold. Each error is a problem of RFC 9457 whose words are fixed: the reason, which may name a session or come
 * from another package, goes to the log only.
 */
final readonly class OfflineSaleController
{
    /**
     * The largest body read: the default ceiling of phil/safe-http, `Limits::$maxBytes`. A sale has at most a few
     * hundred lines and payments, a few dozen kilobytes.
     */
    public const int MAX_BODY = 1_048_576;

    /** The start of the `type` of every error. */
    public const string PROBLEM = 'urn:phil:problem:offline-sale:';

    public function __construct(
        private OfflineSales $sales,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if ('json' !== $request->getContentTypeFormat()) {
            return $this->problem(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'unsupported-type', 'Unsupported media type', 'An offline sale is sent as application/json.');
        }

        try {
            $body = RequestBody::read($request, self::MAX_BODY);
        } catch (RequestBodyTooLarge) {
            return $this->problem(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, 'too-large', 'Sale too large', \sprintf('An offline sale is %d bytes at most.', self::MAX_BODY));
        }

        try {
            $data = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
            [$imported, $now] = $this->sales->import(OfflineSale::fromArray(\is_array($data) ? $data : []), $this->clock->now());
        } catch (OfflineSaleForbidden $forbidden) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'forbidden', 'Sale not allowed', 'This sale may not be imported by whoever sent it.', $forbidden);
        } catch (PosRefused $refused) {
            return $this->problem(Response::HTTP_CONFLICT, 'conflict', 'Sale in conflict', 'The session of the sale takes no sale, or the number of the sale is taken.', $refused);
        } catch (JsonException|DomainError|MoneyException $invalid) {
            // A Money exception is an amount out of range once re-priced: the sale, not the server, is at fault.
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid', 'Sale that cannot be imported', 'The sale cannot be read, is out of bounds, or holds a payment or an item the server does not take.', $invalid);
        }

        $this->entityManager->flush();

        return new JsonResponse(['id' => $imported->id, 'discrepancy' => $imported->discrepancy->minorUnits, 'short' => array_keys($imported->shortLines)], $now ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    private function problem(int $status, string $type, string $title, string $detail, ?Throwable $cause = null): ProblemDetailsResponse
    {
        if ($cause instanceof Throwable) {
            $this->logger?->warning('An offline sale was answered {status}: {reason}', ['status' => $status, 'reason' => $cause->getMessage()]);
        }

        return new ProblemDetailsResponse(ProblemDetails::create($status, self::PROBLEM.$type, $title, $detail));
    }
}
