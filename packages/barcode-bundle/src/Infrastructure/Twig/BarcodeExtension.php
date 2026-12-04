<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Infrastructure\Twig;

use Override;
use Phil\Barcode\Exception\InvalidOption;
use Phil\BarcodeBundle\Application\Barcodes;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * `barcode()`, as a function and a filter: the code of a text in a symbology, `ean13` by default, as inline SVG,
 * built by the library with every text in it escaped for XML, so that Twig prints it as it is. `barcode_scanner()`:
 * the field a handheld scanner or the camera fills, with its Stimulus controller and its live region.
 *
 *     {{ barcode('4006381333931') }}
 *     {{ product.isbn|barcode('isbn13', {module_width: 0.264, title: product.title}) }}
 *     {{ barcode_scanner('code', {label: 'Scan an article'|trans, submit: true}) }}
 */
final class BarcodeExtension extends AbstractExtension
{
    /** The texts and switches a scanner field takes, with their defaults. */
    private const array FIELD = [
        'id' => null,
        'label' => 'Scan a code',
        'submit' => false,
        'camera' => null,
        'announcement' => 'Code read: %code%',
        'camera_error' => 'The camera could not be opened.',
        'start_label' => 'Scan with the camera',
        'stop_label' => 'Stop the camera',
    ];

    /**
     * @param array{prefix: string, group_separator: string, suffix_key: string, camera: bool} $scanner the
     *                                                                                                  configured scanner
     */
    public function __construct(
        private readonly Barcodes $barcodes,
        private readonly array $scanner = ['prefix' => '', 'group_separator' => '', 'suffix_key' => 'Enter', 'camera' => true],
    ) {
    }

    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('barcode', $this->barcodes->svg(...), ['is_safe' => ['html', 'svg']]),
            new TwigFunction('barcode_scanner', $this->scanner(...), ['needs_environment' => true, 'is_safe' => ['html']]),
        ];
    }

    #[Override]
    public function getFilters(): array
    {
        return [new TwigFilter('barcode', $this->barcodes->svg(...), ['is_safe' => ['html', 'svg']])];
    }

    /**
     * The scanner field named `$name`.
     *
     * @param array<string, mixed> $options `id`, the field's identifier, its name by default; `label`; `submit`,
     *                                      whether a code sends the form; `camera`, whether the camera may be used,
     *                                      the configuration's by default; `announcement`, what the live region says,
     *                                      `%code%` standing for the code; `camera_error`, `start_label` and
     *                                      `stop_label`
     *
     * @throws InvalidOption when an option is unknown
     */
    private function scanner(Environment $twig, string $name, array $options = []): string
    {
        $unknown = array_diff(array_keys($options), array_keys(self::FIELD));

        if ([] !== $unknown) {
            throw InvalidOption::of('option of a scanner field', 'one of '.implode(', ', array_keys(self::FIELD)), implode(', ', $unknown));
        }

        $field = [...self::FIELD, ...array_filter($options, static fn (mixed $value): bool => null !== $value)];

        return $twig->render('@PhilBarcode/scanner.html.twig', [
            ...$field,
            'name' => $name,
            'id' => $field['id'] ?? $name,
            'camera' => $field['camera'] ?? $this->scanner['camera'],
            'prefix' => $this->scanner['prefix'],
            'group_separator' => $this->scanner['group_separator'],
            'suffix_key' => $this->scanner['suffix_key'],
        ]);
    }
}
