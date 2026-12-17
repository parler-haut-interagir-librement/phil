<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Integrations;

use Phil\VerificationMarksBundle\Infrastructure\WellKnown\ProofFileDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(ProofFileDocument::class)]
final class ProofFileDocumentTest extends TestCase
{
    private const string TOKEN = '0123456789abcdef0123456789abcdef';

    private const string OTHER = 'fedcba9876543210fedcba9876543210';

    public function testOneLinePerTokenOfEveryHost(): void
    {
        $response = new ProofFileDocument('verification-mark', [self::TOKEN, self::OTHER])->serve(Request::create('https://example.org/.well-known/verification-mark.txt'));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('text/plain; charset=utf-8', $response->headers->get('Content-Type'));
        self::assertSame('verification-mark='.self::TOKEN."\nverification-mark=".self::OTHER."\n", $response->getContent());
    }

    public function testTheTokensOfTheHostAskedFor(): void
    {
        $document = new ProofFileDocument('their-proof', [self::TOKEN], ['other.example' => [self::OTHER]]);

        self::assertSame('their-proof='.self::OTHER."\n", $document->serve(Request::create('https://OTHER.example/.well-known/their-proof.txt'))->getContent());
        self::assertSame('their-proof='.self::TOKEN."\n", $document->serve(Request::create('https://example.org/.well-known/their-proof.txt'))->getContent());
    }

    public function testNoTokenIsNotFound(): void
    {
        $document = new ProofFileDocument(tokens: [], hosts: ['other.example' => [self::OTHER]]);
        $response = $document->serve(Request::create('https://example.org/.well-known/verification-mark.txt'));

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        self::assertSame('', $response->getContent());
        self::assertSame('text/plain; charset=utf-8', $response->headers->get('Content-Type'));
        self::assertSame('verification-mark='.self::OTHER."\n", $document->serve(Request::create('https://other.example/.well-known/verification-mark.txt'))->getContent());
    }
}
