<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure\Http;

use Phil\SpeakersBundle\Infrastructure\Http\SlidesResponse;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(SlidesResponse::class)]
final class SlidesResponseTest extends TestCase
{
    #[DataProvider('labels')]
    public function testTheFileIsADownloadNamedByItsLabel(string $label, string $disposition): void
    {
        $world = World::inMemory();
        $world->event();

        $slides = $world->slides->addFile($world->talk()->id, $label, $world->file("%PDF-1.7\nMaps"));
        $response = SlidesResponse::of($world->slides, $slides);
        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['application/pdf', '13', $disposition, "default-src 'none'; sandbox", 'nosniff'], array_map($response->headers->get(...), ['Content-Type', 'Content-Length', 'Content-Disposition', 'Content-Security-Policy', 'X-Content-Type-Options']));

        ob_start();
        $response->sendContent();
        self::assertSame("%PDF-1.7\nMaps", ob_get_clean());

        $world->removeFiles();
        $this->expectException(NotFoundHttpException::class);
        SlidesResponse::of($world->slides, $slides);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function labels(): iterable
    {
        yield 'plain' => ['Maps', 'attachment; filename=Maps.pdf'];
        yield 'accents' => ['Cartes à Zoé', "attachment; filename=\"Cartes - Zo-.pdf\"; filename*=utf-8''Cartes%20%C3%A0%20Zo%C3%A9.pdf"];
        yield 'a path' => ['..\\../etc/50%', 'attachment; filename=etc-50.pdf'];
        yield 'signs alone' => ['../..', 'attachment; filename=slides.pdf'];
        yield 'an attempt at another header' => ['a"; filename=b.exe', 'attachment; filename="a\\"; filename=b.exe.pdf"'];
    }
}
