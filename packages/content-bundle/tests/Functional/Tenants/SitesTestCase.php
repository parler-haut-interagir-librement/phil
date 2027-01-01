<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\Tenants;

use Override;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Tests\Functional\App\Tenants\SitesKernel;
use Phil\ContentBundle\Tests\Functional\FunctionalTestCase;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The bundle in an application of two sites (`SitesKernel`).
 */
abstract class SitesTestCase extends FunctionalTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return SitesKernel::class;
    }

    /**
     * Each site works in a request of its own, so with nothing managed from the one before.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    protected function on(string $site, callable $work): mixed
    {
        $this->entityManager()->clear();

        return $this->service(TenantContext::class)->within(TenantId::fromString($site), $work);
    }

    protected function publish(string $site, string $slug, string $text, string $kind = 'site_page'): ContentReference
    {
        return $this->on($site, function () use ($slug, $text, $kind): ContentReference {
            $page = $this->contents()->create($kind, 'fr', ['slug' => $slug, 'bodySource' => $text]);
            $this->contents()->publish($page, 'fr');

            return $page;
        });
    }

    protected function visit(string $site, string $path): Response
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $this->entityManager()->clear();

        return $kernel->handle(Request::create('http://'.$site.'.test'.$path));
    }

    protected function bootOn(string $environment): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['environment' => $environment]);
        $this->createSchema();
    }
}
