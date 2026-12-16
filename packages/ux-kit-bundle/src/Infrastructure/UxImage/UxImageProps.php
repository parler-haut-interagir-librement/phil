<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Infrastructure\UxImage;

use InvalidArgumentException;
use Symfony\UX\Image\Fit;
use Symfony\UX\Image\Layout;
use Symfony\UX\Image\Renderer\ImageRendererInterface;
use Symfony\UX\Image\Renderer\RenderOptions;

/**
 * The props of the `Image`, `Picture` and `Hero` recipes from the engine of Symfony UX Image: its provider, its presets,
 * its quality, its formats and its widths make `src`, `srcset`, `sizes`, the `sources` of each type, `width` and
 * `height`, which the recipes then write as their own markup made of classes, without the `style` attribute that
 * Symfony's components always write and a strict `Content-Security-Policy` drops.
 *
 * The options are those of `ux_picture()`: `layout`, `width`, `height`, `fit`, `format`, `quality`, `priority`,
 * `objectFit`, `breakpoints`, `operations` and `preset`. A pinned `format` gives one type and no `sources`, for the
 * `Image` recipe. With `priority`, the props ask the recipe to load the image at once and to preload it: how it loads
 * is the recipe's, so the engine is never told.
 */
final readonly class UxImageProps
{
    /** The options of `ux_picture()`, by the type each one takes. */
    private const array OPTIONS = [
        'layout' => 'string', 'width' => 'int', 'height' => 'int', 'fit' => 'string', 'format' => 'string',
        'quality' => 'int', 'priority' => 'bool', 'objectFit' => 'string', 'breakpoints' => 'array',
        'operations' => 'array', 'preset' => 'string',
    ];

    public function __construct(private ImageRendererInterface $renderer)
    {
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{src: string, width: int, height: int, layout: string, srcset?: string, sizes?: string, sources?: list<array{type: string, srcset: string}>, fit?: string, priority?: true}
     *
     * @throws InvalidArgumentException when an option is unknown or wrong, or the image has no width or no height
     */
    public function of(string $src, array $options = []): array
    {
        $rendered = $this->renderer->renderPicture($src, '', $this->options($options));
        $image = $rendered->imgAttributes;
        $source = $image['src'] ?? null;
        $width = $image['width'] ?? null;
        $height = $image['height'] ?? null;

        if (!\is_string($source) || !\is_string($width) || !\is_string($height)) {
            throw new InvalidArgumentException(\sprintf('The image recipes reserve the space of "%s" before it loads: give its width and its height, or a preset that sets them.', $src));
        }

        $props = ['src' => $source, 'width' => (int) $width, 'height' => (int) $height, 'layout' => $this->layout($options)->value];

        foreach (['srcset', 'sizes'] as $key) {
            if (\is_string($image[$key] ?? null)) {
                $props[$key] = $image[$key];
            }
        }

        if ([] !== $rendered->sources) {
            $props['sources'] = $rendered->sources;
        }

        $fit = \is_array($image['style'] ?? null) ? ($image['style']['object-fit'] ?? null) : null;

        if (\in_array($fit, ['cover', 'contain'], true)) {
            $props['fit'] = $fit;
        }

        if (true === ($options['priority'] ?? false)) {
            $props['priority'] = true;
        }

        return $props;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws InvalidArgumentException when an option is unknown or of the wrong type
     */
    private function options(array $options): RenderOptions
    {
        foreach ($options as $name => $value) {
            $type = self::OPTIONS[$name] ?? throw new InvalidArgumentException(\sprintf('Unknown image option "%s": expected one of "%s".', $name, implode('", "', array_keys(self::OPTIONS))));

            if (null !== $value && $type !== get_debug_type($value)) {
                throw new InvalidArgumentException(\sprintf('The image option "%s" takes a value of type %s, %s given.', $name, $type, get_debug_type($value)));
            }
        }

        $fit = $this->string($options, 'fit');

        return new RenderOptions(
            layout: $this->layout($options),
            width: $this->int($options, 'width'),
            height: $this->int($options, 'height'),
            fit: null === $fit ? null : (Fit::tryFrom($fit) ?? throw new InvalidArgumentException(\sprintf('Invalid "fit" value "%s": expected one of "%s".', $fit, implode('", "', array_column(Fit::cases(), 'value'))))),
            format: $this->string($options, 'format'),
            quality: $this->int($options, 'quality'),
            objectFit: $this->string($options, 'objectFit'),
            breakpoints: $this->breakpoints($options['breakpoints'] ?? null),
            operations: $this->operations($options['operations'] ?? []),
            preset: $this->string($options, 'preset'),
        );
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws InvalidArgumentException when the layout is none of Symfony UX Image
     */
    private function layout(array $options): Layout
    {
        $layout = $this->string($options, 'layout') ?? Layout::Constrained->value;

        return Layout::tryFrom($layout) ?? throw new InvalidArgumentException(\sprintf('Invalid "layout" value "%s": expected one of "%s".', $layout, implode('", "', array_column(Layout::cases(), 'value'))));
    }

    /**
     * @return list<int>|null
     *
     * @throws InvalidArgumentException when the widths are not a list of whole numbers
     */
    private function breakpoints(mixed $breakpoints): ?array
    {
        if (!\is_array($breakpoints)) {
            return null;
        }

        $widths = [];

        foreach ($breakpoints as $key => $width) {
            if ($key !== \count($widths) || !\is_int($width)) {
                throw new InvalidArgumentException('The image option "breakpoints" is a list of widths in pixels.');
            }

            $widths[] = $width;
        }

        return $widths;
    }

    /**
     * @return array<string, array<string, scalar>>
     *
     * @throws InvalidArgumentException when the operations are not a map of providers to maps of names to scalars
     */
    private function operations(mixed $operations): array
    {
        $valid = [];

        foreach (\is_array($operations) ? $operations : [] as $provider => $values) {
            $named = [];

            foreach (\is_array($values) ? $values : [null] as $name => $value) {
                $named[$this->name($name)] = \is_scalar($value) ? $value : throw $this->badOperations();
            }

            $valid[$this->name($provider)] = $named;
        }

        return $valid;
    }

    /**
     * @throws InvalidArgumentException when the key is not a name
     */
    private function name(int|string $key): string
    {
        return \is_string($key) ? $key : throw $this->badOperations();
    }

    private function badOperations(): InvalidArgumentException
    {
        return new InvalidArgumentException('The image option "operations" maps each provider to the names and values of its operations.');
    }

    /**
     * @param array<string, mixed> $options
     */
    private function string(array $options, string $name): ?string
    {
        return \is_string($options[$name] ?? null) ? $options[$name] : null;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function int(array $options, string $name): ?int
    {
        return \is_int($options[$name] ?? null) ? $options[$name] : null;
    }
}
