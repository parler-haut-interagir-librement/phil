<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Functional\App;

use Symfony\Component\HttpFoundation\Response;

/**
 * A page of the test application, in HTML.
 */
final class PageController
{
    public function __invoke(): Response
    {
        return new Response('<!DOCTYPE html><title>Post</title><p>A post.</p>', Response::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
