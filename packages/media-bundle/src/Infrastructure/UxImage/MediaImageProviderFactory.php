<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\UxImage;

use Override;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Infrastructure\Twig\MediaExtension;
use Symfony\UX\Image\Exception\InvalidArgumentException;
use Symfony\UX\Image\Provider\AbstractProviderFactory;
use Symfony\UX\Image\Provider\Dsn;
use Symfony\UX\Image\Provider\ProviderFactoryInterface;
use Symfony\UX\Image\Provider\ProviderInterface;

/**
 * Makes the `phil-media` provider of symfony/ux-image from its DSN, `phil-media://default`: the one library of the
 * application, which takes no option.
 */
final class MediaImageProviderFactory extends AbstractProviderFactory implements ProviderFactoryInterface
{
    public const string DSN = 'phil-media://default';

    public function __construct(
        private readonly MediaLibrary $library,
        private readonly MediaExtension $urls,
    ) {
    }

    /**
     * @throws InvalidArgumentException when the DSN names another library, or gives an option
     */
    #[Override]
    public function create(Dsn $dsn): ProviderInterface
    {
        if ('default' !== $dsn->getHost() || null !== $dsn->getPath()) {
            throw new InvalidArgumentException(\sprintf('The "phil-media" image provider has one library: write "%s".', self::DSN));
        }

        $this->resolveOptions($dsn);

        return new MediaImageProvider($this->library, $this->urls);
    }

    /**
     * @return list<string>
     */
    #[Override]
    protected function getSupportedSchemes(): array
    {
        return [MediaImageProvider::NAME];
    }
}
