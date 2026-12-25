<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use JsonException;
use Override;
use Phil\Listings\Criteria;
use Phil\Listings\Criterion;
use Phil\Listings\CriterionType;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\Listing;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\ListingStatus;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\ModerationReason;
use Phil\Listings\Title;
use Phil\MatchmakingBundle\Application\Matchmaking;
use Phil\MatchmakingBundle\Domain\AcceptanceMode;
use Phil\MatchmakingBundle\Domain\Contract\PartnerListings;
use Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable;
use Phil\MatchmakingBundle\Domain\PlacePreference;

/**
 * The searches for partners in `<prefix>listing` of {@see MatchmakingTables}, on any platform Doctrine DBAL supports.
 *
 * A search is read by kind, status and folded area: a visitor's search reads at most {@see Matchmaking::MAX_SCANNED}
 * rows, newest publication first. Saving a listing leaves the acceptance mode its author chose alone; the mode is
 * saved on the listing's row, after the listing itself. The role of the application needs `SELECT`, `INSERT` and
 * `UPDATE` on the table.
 */
final readonly class DbalPartnerListings implements PartnerListings
{
    private const string COLUMNS = 'id, kind, author, title, criteria, area, exact, minimum_age, status, created_at, published_at, expires_at, extensions, reminded_at, reporters, moderation_reason';

    /** The criteria are the deepest: a list of objects, each with its list of choices, whose values PHP counts as one more level. */
    private const int JSON_DEPTH = 4;

    private string $table;

    public function __construct(
        private Connection $connection,
        string $prefix = MatchmakingTables::DEFAULT_PREFIX,
    ) {
        $this->table = MatchmakingTables::listings($prefix);
    }

    #[Override]
    public function add(Listing $listing): bool
    {
        return StoredRows::insert($this->connection, $this->table, ['id' => $listing->id->value] + $this->values($listing));
    }

    #[Override]
    public function save(Listing $listing): void
    {
        StoredRows::upsert($this->connection, $this->table, ['id' => $listing->id->value], $this->values($listing));
    }

    #[Override]
    public function get(ListingId $id): ?Listing
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE id = ?', [$id->value]);

        return false === $row ? null : $this->listing($row);
    }

    #[Override]
    public function visible(ListingKind $kind, PlacePreference $place, DateTimeImmutable $at): iterable
    {
        $areaKey = $place->areaKey();
        $places = array_filter([$place->online ? 'area_key IS NULL' : null, null === $areaKey ? null : 'area_key = ?']);
        $params = [$kind->value, ListingStatus::Published->value, StoredRows::write($at)];

        if (null !== $areaKey) {
            $params[] = $areaKey;
        }

        $sql = 'SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE kind = ? AND status = ? AND expires_at > ? AND ('.implode(' OR ', $places).') ORDER BY published_at DESC, id';

        return $this->listings($sql, $params, Matchmaking::MAX_SCANNED);
    }

    #[Override]
    public function expiringBy(ListingKind $kind, DateTimeImmutable $by, int $limit): iterable
    {
        $sql = 'SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE kind = ? AND status = ? AND expires_at <= ? ORDER BY expires_at, id';

        return $this->listings($sql, [$kind->value, ListingStatus::Published->value, StoredRows::write($by)], $limit);
    }

    #[Override]
    public function saveAcceptance(ListingId $listing, AcceptanceMode $mode): void
    {
        $this->connection->update($this->table, ['acceptance' => $mode->value], ['id' => $listing->value]);
    }

    #[Override]
    public function acceptanceOf(ListingId $listing): ?AcceptanceMode
    {
        $mode = $this->connection->fetchOne('SELECT acceptance FROM '.$this->table.' WHERE id = ?', [$listing->value]);

        if (false === $mode || null === $mode) {
            return null;
        }

        return (\is_string($mode) ? AcceptanceMode::tryFrom($mode) : null) ?? throw StoredRowUnreadable::column($this->table, 'acceptance');
    }

    /**
     * @param list<string> $params
     *
     * @return list<Listing>
     */
    private function listings(string $sql, array $params, int $limit): array
    {
        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery($sql, $limit);

        return array_map($this->listing(...), $this->connection->fetchAllAssociative($sql, $params));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function listing(array $row): Listing
    {
        $t = $this->table;
        $status = ListingStatus::tryFrom(StoredRows::text($row, 'status', $t)) ?? throw StoredRowUnreadable::column($t, 'status');
        $area = StoredRows::textOrNull($row, 'area', $t);
        $exact = StoredRows::textOrNull($row, 'exact', $t);
        $reason = StoredRows::textOrNull($row, 'moderation_reason', $t);

        try {
            return Listing::restore(
                ListingId::of(StoredRows::text($row, 'id', $t)),
                ListingKind::of(StoredRows::text($row, 'kind', $t)),
                MemberId::of(StoredRows::text($row, 'author', $t)),
                Title::of(StoredRows::text($row, 'title', $t)),
                $this->criteria(StoredRows::text($row, 'criteria', $t)),
                null === $area ? Location::online() : Location::area($area, $exact),
                StoredRows::integerOrNull($row, 'minimum_age', $t),
                $status,
                StoredRows::instant($row, 'created_at', $t),
                StoredRows::instantOrNull($row, 'published_at', $t),
                StoredRows::instantOrNull($row, 'expires_at', $t),
                StoredRows::integer($row, 'extensions', $t),
                StoredRows::instantOrNull($row, 'reminded_at', $t),
                array_map(MemberId::of(...), $this->strings($this->decoded(StoredRows::text($row, 'reporters', $t), 'reporters'), 'reporters')),
                null === $reason ? null : ModerationReason::of($reason),
            );
        } catch (InvalidListing $invalidListing) {
            throw StoredRowUnreadable::row($t, $invalidListing);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function criterion(Criterion $criterion): array
    {
        return match ($criterion->type) {
            CriterionType::Choice => ['name' => $criterion->name, 'type' => $criterion->type->value, 'choices' => $criterion->choices],
            CriterionType::Range => ['name' => $criterion->name, 'type' => $criterion->type->value, 'min' => $criterion->min, 'max' => $criterion->max],
            CriterionType::Flag => ['name' => $criterion->name, 'type' => $criterion->type->value, 'flag' => $criterion->flag],
        };
    }

    private function criteria(string $json): Criteria
    {
        $criteria = [];

        foreach ($this->decoded($json, 'criteria') as $data) {
            $data = \is_array($data) ? $data : throw StoredRowUnreadable::column($this->table, 'criteria');
            $criteria[] = match ($data['type'] ?? null) {
                CriterionType::Choice->value => Criterion::choice($this->field($data, 'name', 'string'), $this->strings($data['choices'] ?? null, 'criteria')),
                CriterionType::Range->value => Criterion::range($this->field($data, 'name', 'string'), $this->field($data, 'min', 'int'), $this->field($data, 'max', 'int')),
                CriterionType::Flag->value => Criterion::flag($this->field($data, 'name', 'string'), $this->field($data, 'flag', 'bool')),
                default => throw StoredRowUnreadable::column($this->table, 'criteria'),
            };
        }

        return Criteria::of($criteria);
    }

    /**
     * @template T of 'string'|'int'|'bool'
     *
     * @param array<array-key, mixed> $data
     * @param T                       $type
     *
     * @return (T is 'string' ? string : (T is 'int' ? int : bool))
     */
    private function field(array $data, string $key, string $type): string|int|bool
    {
        $value = $data[$key] ?? null;

        if (get_debug_type($value) !== $type) {
            throw StoredRowUnreadable::column($this->table, 'criteria');
        }

        /** @var string|int|bool $value */
        return $value;
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $strings, string $column): array
    {
        if (!\is_array($strings) || !array_is_list($strings) || !array_all($strings, static fn (mixed $string): bool => \is_string($string))) {
            throw StoredRowUnreadable::column($this->table, $column);
        }

        /** @var list<string> $strings */
        return $strings;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decoded(string $json, string $column): array
    {
        try {
            $data = json_decode($json, true, self::JSON_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw StoredRowUnreadable::column($this->table, $column, $jsonException);
        }

        return \is_array($data) ? $data : throw StoredRowUnreadable::column($this->table, $column);
    }

    private function json(mixed $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function values(Listing $listing): array
    {
        return [
            'kind' => $listing->kind->value,
            'author' => $listing->author->value,
            'title' => $listing->title->value,
            'criteria' => $this->json(array_map($this->criterion(...), $listing->criteria->all())),
            'area' => $listing->location->area,
            'area_key' => null === $listing->location->area ? null : PlacePreference::key($listing->location->area),
            'exact' => $listing->location->exact,
            'minimum_age' => $listing->minimumAge,
            'status' => $listing->status->value,
            'created_at' => StoredRows::write($listing->createdAt),
            'published_at' => StoredRows::writeOrNull($listing->publishedAt),
            'expires_at' => StoredRows::writeOrNull($listing->expiresAt),
            'extensions' => $listing->extensions,
            'reminded_at' => StoredRows::writeOrNull($listing->remindedAt),
            'reporters' => $this->json(array_map(static fn (MemberId $reporter): string => $reporter->value, $listing->reporters)),
            'moderation_reason' => $listing->moderationReason?->value,
        ];
    }
}
