<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\Http;

use Phil\ContentTransfer\Contract\SourceSiteInterface;
use Phil\ContentTransfer\Exception\ContentTransferExceptionInterface;
use Phil\ContentTransfer\Exporter;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\PackageJson;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The source site's export, for the target sites that pull from it: `GET ?root[]=page:42&depth=3` with a bearer token
 * the configuration lists answers the package of these roots, as a JSON document. Anything else is answered without
 * a body worth reading: 401 without a known token, 400 for roots or a depth the export refuses, or for an export past
 * its item limit or its byte budget, 64 MiB at most, which the target site would refuse to read.
 *
 * The application's source site gives only what may leave the site: the export follows the references it returns.
 */
final readonly class ExportController
{
    public const string ROUTE = 'phil_content_transfer_export';

    /** Shorter tokens are never accepted, whatever the configuration lists: they could be guessed. */
    public const int MIN_TOKEN_BYTES = 32;

    /** @var list<string> */
    private array $tokenHashes;

    /**
     * @param list<string> $tokens   the bearer tokens accepted, each for a target site
     * @param int          $maxBytes the budget of the media files in base 64
     */
    public function __construct(
        private SourceSiteInterface $source,
        private Origin $origin,
        private ClockInterface $clock,
        #[SensitiveParameter]
        array $tokens,
        private int $maxDepth,
        private int $maxBytes = PackageJson::MAX_BYTES,
    ) {
        $hashes = [];

        foreach ($tokens as $token) {
            if (\strlen($token) >= self::MIN_TOKEN_BYTES) {
                $hashes[] = hash('sha256', $token);
            }
        }

        $this->tokenHashes = $hashes;
    }

    public function __invoke(Request $request): Response
    {
        if (!$this->authorized($request)) {
            return new Response('', Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer', 'Cache-Control' => 'no-store']);
        }

        try {
            $roots = $this->roots($request);
            $depth = $this->depth($request);
            $json = PackageJson::encode(new Exporter($this->source, $this->clock)->export($this->origin, $roots, $depth, maxBytes: $this->maxBytes));
        } catch (BadRequestException|ContentTransferExceptionInterface $exception) {
            return new Response($exception->getMessage(), Response::HTTP_BAD_REQUEST, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }

        return new Response($json, Response::HTTP_OK, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorized(Request $request): bool
    {
        $header = (string) $request->headers->get('Authorization');

        if (1 !== preg_match('/^Bearer ([\x21-\x7E]+)$/D', $header, $match)) {
            return false;
        }

        $given = hash('sha256', $match[1]);
        $known = false;

        // Every token is compared, so that the time taken does not tell which one was close.
        foreach ($this->tokenHashes as $hash) {
            $known = hash_equals($hash, $given) || $known;
        }

        return $known;
    }

    /**
     * @return non-empty-list<ItemRef>
     *
     * @throws BadRequestException|ContentTransferExceptionInterface
     */
    private function roots(Request $request): array
    {
        $roots = [];

        foreach ($request->query->all('root') as $key) {
            $roots[] = ItemRef::fromKey(\is_string($key) ? $key : '');
        }

        return [] === $roots ? throw new BadRequestException('Name the items to export: root[]=kind:id.') : $roots;
    }

    /**
     * @throws BadRequestException
     */
    private function depth(Request $request): int
    {
        $depth = $request->query->getString('depth', (string) $this->maxDepth);

        $refused = new BadRequestException(\sprintf('The depth is a whole number from 0 to %d.', $this->maxDepth));

        if (1 !== preg_match('/^\d{1,2}$/D', $depth)) {
            throw $refused;
        }

        $value = (int) $depth;

        return $value > $this->maxDepth ? throw $refused : $value;
    }
}
