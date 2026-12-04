<?php

declare(strict_types=1);

namespace Phil\UxKitShadcn\Tests\Functional\App;

use Override;
use Symfony\UX\Image\ImageTransformation;
use Symfony\UX\Image\Provider\Dsn;
use Symfony\UX\Image\Provider\ProviderFactoryInterface;
use Symfony\UX\Image\Provider\ProviderInterface;

/**
 * A provider of Symfony UX Image for the tests, `query://local`, that writes what it is asked in the query string of an
 * address of the site, `/img/hall.jpg?w=480&h=320&fit=cover&fm=avif&q=70`, as an image CDN of its own would.
 */
final class QueryImageProvider implements ProviderInterface, ProviderFactoryInterface
{
    #[Override]
    public function getName(): string
    {
        return 'query';
    }

    #[Override]
    public function generateUrl(ImageTransformation $transformation): string
    {
        return '/img/'.$transformation->path.'?'.http_build_query([
            'w' => $transformation->width,
            'h' => $transformation->height,
            'fit' => $transformation->fit?->value,
            'fm' => $transformation->format,
            'q' => $transformation->quality,
        ]);
    }

    #[Override]
    public function getSupportedOperations(): array
    {
        return [];
    }

    #[Override]
    public function getSupportedFormats(): array
    {
        return ['avif', 'webp', 'jpeg'];
    }

    #[Override]
    public function supportsAutoFormat(): bool
    {
        return false;
    }

    #[Override]
    public function create(Dsn $dsn): ProviderInterface
    {
        return $this;
    }

    #[Override]
    public function supports(Dsn $dsn): bool
    {
        return 'query' === $dsn->getScheme();
    }
}
