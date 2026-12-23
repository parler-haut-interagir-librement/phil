<?php

declare(strict_types=1);

namespace Phil\IndexnowBundle\Infrastructure\Http;

use Phil\Indexnow\IndexNow;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves the key file of a declared site, which search engines read to check that the site sent the addresses. Any
 * other host or path answers 404, as a file that does not exist: the route matches every `{key}.txt`, and only the
 * key of the host asked, at the path of its file, is served. The low priority leaves the text files of the application,
 * such as `/llms-full.txt`, to its own routes.
 */
#[Route('/{key}.txt', name: self::ROUTE, requirements: ['key' => '[A-Za-z0-9-]{8,128}'], methods: ['GET', 'HEAD'], priority: -1024)]
final readonly class KeyFileController
{
    public const string ROUTE = 'phil_indexnow_key_file';

    /** A key changes rarely; a day keeps a crawler that checks it often off the application. */
    private const int MAX_AGE = 86400;

    public function __construct(
        private IndexNow $indexNow,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $key = $this->indexNow->keyFile($request->getHost(), $request->getPathInfo());

        if (null === $key) {
            throw new NotFoundHttpException('No IndexNow key file is served at this address.');
        }

        $response = new Response($key, headers: [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPublic();
        $response->setMaxAge(self::MAX_AGE);

        return $response;
    }
}
