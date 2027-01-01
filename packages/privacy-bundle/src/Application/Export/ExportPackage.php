<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Application\Export;

use Generator;
use Phil\PrivacyBundle\Application\Contract\ExportReadme;
use Psr\Clock\ClockInterface;

/**
 * An access answer as one ZIP archive a person can open: one JSON file per module, `<module>.json`, in module order,
 * then a `README.txt` that says what it is and what each file holds. It comes last because it counts what they hold.
 */
final readonly class ExportPackage
{
    public const string README = 'README.txt';

    public function __construct(
        private ExportReadme $readme,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, array<string, mixed>> $sections by module name, as `SubjectExport` assembles them
     *
     * @return string the archive's bytes
     */
    public function zip(array $sections): string
    {
        return implode('', [...$this->stream($sections)]);
    }

    /**
     * The archive's bytes as each module is given: with `SubjectExport::sections()`, only one module is in memory at a
     * time.
     *
     * @param iterable<string, array<string, mixed>> $sections by module name
     *
     * @return Generator<int, string>
     */
    public function stream(iterable $sections): Generator
    {
        $now = $this->clock->now();
        $archive = new ZipFile($now);
        $counts = [];

        foreach ($sections as $module => $data) {
            $counts[$module] = \count(array_filter($data, static fn (mixed $value): bool => null !== $value && [] !== $value));
            // A module that keeps nothing is an empty object, as any other section is an object.
            $json = [] === $data ? '{}' : json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);

            yield $archive->file($module.'.json', $json."\n");
        }

        yield $archive->file(self::README, $this->readme->render($counts, $now)).$archive->end();
    }
}
