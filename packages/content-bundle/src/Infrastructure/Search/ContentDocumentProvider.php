<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Search;

use Override;
use Phil\ContentBundle\Domain\Capability\BodyCapable;
use Phil\ContentBundle\Domain\Capability\ExcerptCapable;
use Phil\ContentBundle\Domain\Capability\SeoCapable;
use Phil\ContentBundle\Domain\Content\DimensionContent;
use Phil\ContentBundle\Domain\Dimension\DimensionKey;
use Phil\ContentBundle\Domain\Dimension\Stage;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\Repository\DimensionContentRepository;
use Phil\ContentBundle\Domain\ValueObject\Body;
use Phil\ContentBundle\Infrastructure\Doctrine\ContentRoots;
use Phil\ContentBundle\Infrastructure\Tenancy\EveryTenant;
use Phil\ContentBundle\Infrastructure\Tenancy\ScopedKinds;
use Phil\LocaleDimensions\DeclaredLocales;
use Phil\LocaleDimensions\Locale;
use Phil\LocaleDimensions\Version;
use Phil\SearchBundle\Application\Contract\VisibleDocuments;
use Phil\SearchBundle\Application\DocumentProvider;
use Phil\SearchBundle\Domain\ValueObject\Document;
use Phil\Ujo\Exception\UjoException;
use Phil\Ujo\Json\JsonDecoder;
use Phil\Ujo\Text\PlainText;

/**
 * What readers see, fed to `phil/search-bundle`: one document per live localized row of the declared roots, kept up to
 * date at each Doctrine flush — a publication adds or replaces it, unpublishing removes it.
 *
 * - **Its text**: `title`, the excerpt title or else the SEO title; `body`, the passage of the published UJO
 *   (Universal JSON Output) in the row's own language; and each passage another language tunes, as
 *   `body_<language>` — `body_en` for an English quotation in a French page —, so an index reads each in its language.
 * - **Its filters**: `kind`, the resource key; `locale`, the locale of the row; `reference`, the content to link to;
 *   for a kind whose contents each belong to a tenant, `tenant`, the tenant of the content.
 * - **Its identifier**: the kind, the identifier of the root and the locale, as `news-42-fr`. Of a
 *   content that belongs to a tenant, it starts with a digest of the tenant, `T-<32 hexadecimal digits>-page-42-fr`: two
 *   tenants whose databases share an index do not overwrite each other's documents.
 * - **A search shows the documents of the tenant at work**, and those of the kinds every tenant shares, whatever the
 *   index holds (`VisibleDocuments`).
 * - A row marked `noindex` is not found: it has no document.
 *
 * The whole index is rebuilt from every root of every kind, in each declared locale, those of every tenant included:
 * rebuilt for one tenant, it would lose the others.
 */
final readonly class ContentDocumentProvider implements DocumentProvider, VisibleDocuments
{
    public const string DEFAULT_INDEX = 'content';

    /**
     * The identifier of a document that belongs to a tenant; a resource key starts with a lowercase letter.
     */
    private const string TENANT_ID = '/^T-[0-9a-f]{32}-/';

    public function __construct(
        private ContentRoots $contentRoots,
        private ContentRootRepository $roots,
        private DimensionContentRepository $rows,
        private DeclaredLocales $locales,
        private string $index = self::DEFAULT_INDEX,
        private JsonDecoder $decoder = new JsonDecoder(),
        private PlainText $text = new PlainText(),
        private ?ScopedKinds $tenants = null,
        private ?EveryTenant $everyTenant = null,
    ) {
    }

    #[Override]
    public function index(): string
    {
        return $this->index;
    }

    #[Override]
    public function supports(object $resource): bool
    {
        if (!$resource instanceof DimensionContent) {
            return false;
        }

        $dimension = $resource->dimension();

        return Stage::Live === $dimension->stage && $dimension->isLocalized() && \in_array($resource->root()::class, array_map($this->contentRoots->classOf(...), $this->contentRoots->resourceKeys()), true);
    }

    #[Override]
    public function document(object $resource): ?Document
    {
        if (!$resource instanceof DimensionContent || ($resource instanceof SeoCapable && true === $resource->getSeoNoIndex())) {
            return null;
        }

        $locale = $resource->dimension()->locale;
        $reference = $this->roots->referenceOf($resource->root());

        if (!$locale instanceof Locale) {
            return null;
        }

        $filters = ['kind' => $reference->resourceKey, 'locale' => $locale->value, 'reference' => $reference->toString()];

        if ($this->belongsToTenant($resource)) {
            $tenant = $this->tenant($resource);

            // A content nobody owns is shown to nobody.
            if (null === $tenant) {
                return null;
            }

            $filters['tenant'] = $tenant;
        }

        $text = array_filter(['title' => $this->title($resource), ...$this->passages($resource, $locale)], static fn (string $value): bool => '' !== $value);

        return Document::of($this->index, $this->id($resource), $text, $filters);
    }

    #[Override]
    public function id(object $resource): string
    {
        if (!$resource instanceof DimensionContent) {
            return '';
        }

        $reference = $this->roots->referenceOf($resource->root());

        $prefix = $this->belongsToTenant($resource) ? self::prefix($this->tenant($resource) ?? '') : '';

        return $prefix.$reference->resourceKey.'-'.$reference->resourceId.'-'.($resource->dimension()->locale->value ?? '');
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string>
     */
    #[Override]
    public function visible(array $ids): array
    {
        $active = $this->tenants?->active();
        $own = null === $active ? null : self::prefix($active);

        return array_values(array_filter($ids, static fn (string $id): bool => 1 !== preg_match(self::TENANT_ID, $id) || (null !== $own && str_starts_with($id, $own))));
    }

    #[Override]
    public function all(): iterable
    {
        foreach ($this->contentRoots->resourceKeys() as $resourceKey) {
            foreach ($this->read(fn (): array => $this->roots->findAll($resourceKey)) as $root) {
                foreach ($this->locales->all() as $locale) {
                    $row = $this->read(function () use ($root, $locale): ?DimensionContent {
                        $version = $this->rows->latestLocalizedVersion($root, Stage::Live, $locale);

                        return $version instanceof Version ? $this->rows->find($root, DimensionKey::localized($locale, Stage::Live, $version)) : null;
                    });

                    if ($row instanceof DimensionContent) {
                        yield $row;
                    }
                }
            }
        }
    }

    private function belongsToTenant(DimensionContent $row): bool
    {
        return $this->tenants?->isScoped($this->contentRoots->resourceKeyOf($row->root())) ?? false;
    }

    /**
     * The tenant is read from the content, never from the tenant at work: a worker has none.
     */
    private function tenant(DimensionContent $row): ?string
    {
        return $this->read(fn (): ?string => $this->tenants?->owner($row->root()));
    }

    private static function prefix(string $tenant): string
    {
        return 'T-'.substr(hash('sha256', $tenant), 0, 32).'-';
    }

    /**
     * Never around a `yield`, which would leave the filter suspended for the code that reads the generator.
     *
     * @template T
     *
     * @param callable(): T $read
     *
     * @return T
     */
    private function read(callable $read): mixed
    {
        return $this->everyTenant instanceof EveryTenant ? $this->everyTenant->read($read) : $read();
    }

    private function title(DimensionContent $row): string
    {
        $title = $row instanceof ExcerptCapable ? $row->getExcerptTitle() : null;
        $title ??= $row instanceof SeoCapable ? $row->getSeoTitle() : null;

        return trim($title ?? '');
    }

    /**
     * The passages of the published body by language: `body` for the row's own, `body_<language>` for the others.
     *
     * @return array<string, string>
     */
    private function passages(DimensionContent $row, Locale $locale): array
    {
        $body = $row instanceof BodyCapable ? $row->getBody() : null;

        if (!$body instanceof Body || 'ujo' !== $body->format) {
            return [];
        }

        try {
            $document = $this->decoder->decode($body->source);
        } catch (UjoException) {
            return [];
        }

        $own = strtolower($locale->toLanguageTag());
        $fields = [];

        foreach ($this->text->passages($document, $own) as $language => $passage) {
            $field = $language === $own ? 'body' : 'body_'.preg_replace('/[^a-z0-9]+/', '_', $language);

            if (1 === preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $field)) {
                $fields[$field] = $passage;
            }
        }

        return $fields;
    }
}
