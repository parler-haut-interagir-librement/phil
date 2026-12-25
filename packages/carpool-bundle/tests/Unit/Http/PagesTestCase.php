<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Http;

use Override;
use Phil\CarpoolBundle\Tests\Unit\Fixture\Pages;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\Response;

/**
 * The pages of the event `spring`, and what every one of them holds to.
 */
abstract class PagesTestCase extends TestCase
{
    protected const string NOBODY = '01963a1e-0000-7000-8000-000000000009';

    protected Pages $pages;

    protected World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->pages = new Pages();
        $this->world = $this->pages->world;
        $this->world->event();
        $this->world->event('autumn');
    }

    protected static function assertPage(int $status, Response $response): void
    {
        self::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
    }

    protected static function assertRedirect(string $target, Response $response): void
    {
        self::assertPage(303, $response);
        self::assertSame($target, $response->headers->get('Location'));
    }

    protected static function assertAlert(string $message, Response $response): void
    {
        self::assertPage(422, $response);
        self::assertSame($message, Pages::crawl($response)->filter('#refusal[role=alert]')->text());
    }

    protected static function assertStatus(string $message, Response $response): void
    {
        self::assertPage(200, $response);
        self::assertSame($message, Pages::crawl($response)->filter('p[role=status]')->text());
    }

    /**
     * What the browser sends of a form.
     *
     * @return array<string, mixed>
     */
    protected static function values(Form $form): array
    {
        $values = [];

        foreach ($form->getValues() as $name => $value) {
            $values[(string) $name] = $value;
        }

        return $values;
    }
}
