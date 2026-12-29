<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Application\Editing;

use Phil\ContentBundle\Application\Persistence\ContentTransaction;
use Phil\ContentBundle\Application\Pipeline\ContentNormalizer;
use Phil\ContentBundle\Application\Publication\ContentVersions;
use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Content\DimensionContent;
use Phil\ContentBundle\Domain\Dimension\DimensionKey;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\ContentBundle\Domain\Repository\DimensionContentRepository;
use Phil\LocaleDimensions\Locale;
use Phil\LocaleDimensions\Version;

/**
 * The revision of a draft: a digest of the normalized values that publishing the locale would put online, from the
 * shared row and the localized row of the latest version. Two drafts that say the same thing have the same revision,
 * whatever their version or their place in the workflow; a locale without a draft has one too.
 */
final readonly class DraftRevisions
{
    /**
     * Left out: the stamps of the workflow, and the HTML, which is compiled again from the source.
     */
    private const array IGNORED = ['workflowPlace' => true, 'workflowPublished' => true, 'bodyHtml' => true];

    public function __construct(
        private ContentVersions $versions,
        private DimensionContentRepository $rows,
        private ContentNormalizer $normalizer,
        private ContentTransaction $transaction,
    ) {
    }

    public function of(ContentRoot $root, Locale $locale): string
    {
        return $this->digest($this->rows($root, $locale));
    }

    /**
     * The revision as the store holds it now, not as it was loaded earlier in the request: for a caller that holds the
     * lock of the root (`ContentRootRepository::lock()`).
     */
    public function stored(ContentRoot $root, Locale $locale): string
    {
        // Refreshing a row would drop its pending changes.
        $this->transaction->flush();
        $rows = $this->rows($root, $locale);

        foreach (array_filter($rows) as $row) {
            $this->rows->refresh($row);
        }

        return $this->digest($rows);
    }

    /**
     * @return array{DimensionContent|null, DimensionContent|null} the shared and the localized draft rows
     */
    private function rows(ContentRoot $root, Locale $locale): array
    {
        $version = $this->versions->latestDraft($root);

        if (!$version instanceof Version) {
            return [null, null];
        }

        return [
            $this->rows->find($root, DimensionKey::unlocalized(Stage::Draft, $version)),
            $this->rows->find($root, DimensionKey::localized($locale, Stage::Draft, $version)),
        ];
    }

    /**
     * @param array{DimensionContent|null, DimensionContent|null} $rows
     */
    private function digest(array $rows): string
    {
        $values = array_map(fn (?DimensionContent $row): ?array => $row instanceof DimensionContent ? array_diff_key($this->normalizer->normalize($row), self::IGNORED) : null, $rows);

        return hash('sha256', json_encode(self::sorted($values), \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * The JSON columns of MySQL give the keys of an object back in an order of their own.
     */
    private static function sorted(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }
}
