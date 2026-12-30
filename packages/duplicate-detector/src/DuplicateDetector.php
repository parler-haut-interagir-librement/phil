<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

use Phil\DuplicateDetector\Blocking\BlockingKeyInterface;
use Phil\DuplicateDetector\Blocking\FieldPrefix;
use Phil\DuplicateDetector\Blocking\FieldValue;
use Phil\DuplicateDetector\Contract\DismissedPairsInterface;
use Phil\DuplicateDetector\Exception\InvalidConfiguration;
use Phil\DuplicateDetector\Exception\InvalidRecord;
use Phil\DuplicateDetector\Exception\LimitReached;

/**
 * Compares records by their rules, finds the candidates of one record, and scans a set by blocking. It proposes and
 * explains; it never merges: a person decides, with MergePlanner.
 */
final readonly class DuplicateDetector
{
    /**
     * @param list<Rule>                 $rules    1 to 64, one per field
     * @param list<BlockingKeyInterface> $blocking the keys of a scan; none puts every record in one block
     */
    public function __construct(
        private array $rules,
        private Thresholds $thresholds = new Thresholds(),
        private array $blocking = [],
        private ?DismissedPairsInterface $dismissed = null,
        private Limits $limits = new Limits(),
    ) {
        $count = \count($rules);

        if ($count < 1 || $count > 64) {
            throw InvalidConfiguration::because(\sprintf('a detector has 1 to 64 rules; got %d', $count));
        }

        $fields = [];

        foreach ($rules as $rule) {
            if (isset($fields[$rule->field])) {
                throw InvalidConfiguration::because(\sprintf('the field "%s" has two rules', $rule->field));
            }

            $fields[$rule->field] = $rule;
        }
    }

    /**
     * Compares two records. A sensitive field is read only when `$sensitive` says the caller may.
     */
    public function compare(Record $left, Record $right, bool $sensitive = false): Comparison
    {
        if ($left->id === $right->id) {
            throw InvalidRecord::because(\sprintf('the record "%s" is not compared with itself', $left->id));
        }

        $this->guard($left);
        $this->guard($right);
        $fields = [];
        $score = 0.0;

        foreach ($this->rules as $rule) {
            $field = $this->score($rule, $left, $right, $sensitive);
            $fields[] = $field;
            $score += $field->weight;
        }

        return new Comparison($left->id, $right->id, $fields, $score, $this->thresholds->verdict($score));
    }

    /**
     * The duplicates and the pairs to review of one record among others — those a search found while it is written —,
     * the highest score first. The record itself and the dismissed pairs are left out.
     *
     * @param iterable<Record> $others
     *
     * @return list<Comparison>
     */
    public function candidatesFor(Record $record, iterable $others, bool $sensitive = false): array
    {
        $found = [];
        $read = 0;

        foreach ($others as $other) {
            if (++$read > $this->limits->records) {
                throw LimitReached::records($this->limits->records);
            }

            if ($other->id === $record->id || $this->isDismissed($record->id, $other->id)) {
                continue;
            }

            $comparison = $this->compare($record, $other, $sensitive);

            if (Verdict::Distinct !== $comparison->verdict) {
                $found[] = $comparison;
            }
        }

        return $this->sorted($found);
    }

    /**
     * Scans a set: the records that share a blocking key are compared once per pair, the dismissed pairs left out. A
     * block larger than the bound is not compared and is named in the result; the bound on pairs stops the scan. Unless
     * `$sensitive` says the caller may read them, the blocking keys get the records without their sensitive fields.
     *
     * @param iterable<Record> $records
     */
    public function scan(iterable $records, bool $sensitive = false): ScanResult
    {
        $all = $this->read($records);
        $withheld = $sensitive ? [] : $this->withheldFields();
        $found = [];
        $oversized = [];
        $seen = [];
        $compared = 0;

        foreach ($this->blocks($all, $sensitive) as $key => $members) {
            $size = \count($members);

            if ($size > $this->limits->blockSize) {
                $oversized[$key] = $size;

                continue;
            }

            foreach ($members as $i => $position) {
                for ($j = $i + 1; $j < $size; ++$j) {
                    $left = $all[$position];
                    $right = $all[$members[$j]];
                    $pair = InMemoryDismissedPairs::key($left->id, $right->id);

                    if (isset($seen[$pair])) {
                        continue;
                    }

                    if ($compared === $this->limits->pairs) {
                        return new ScanResult($this->sorted($found), $compared, $oversized, true, $withheld);
                    }

                    $seen[$pair] = $pair;

                    if ($this->isDismissed($left->id, $right->id)) {
                        continue;
                    }

                    ++$compared;
                    $comparison = $this->compare($left, $right, $sensitive);

                    if (Verdict::Distinct !== $comparison->verdict) {
                        $found[] = $comparison;
                    }
                }
            }
        }

        return new ScanResult($this->sorted($found), $compared, $oversized, withheld: $withheld);
    }

    /**
     * Reads the records of a scan, within the bound, each identifier once, each value checked.
     *
     * @param iterable<Record> $records
     *
     * @return list<Record>
     */
    private function read(iterable $records): array
    {
        $all = [];
        $ids = [];

        foreach ($records as $record) {
            if (\count($all) === $this->limits->records) {
                throw LimitReached::records($this->limits->records);
            }

            if (isset($ids[$record->id])) {
                throw InvalidRecord::because(\sprintf('the record "%s" is given twice', $record->id));
            }

            $this->guard($record);
            $ids[$record->id] = $record;
            $all[] = $record;
        }

        return $all;
    }

    private function score(Rule $rule, Record $left, Record $right, bool $sensitive): FieldScore
    {
        if ($rule->sensitive && !$sensitive) {
            return new FieldScore($rule->field, FieldOutcome::Sensitive);
        }

        $a = $rule->normalize($left->value($rule->field));
        $b = $rule->normalize($right->value($rule->field));

        if (null === $a || null === $b) {
            return new FieldScore($rule->field, FieldOutcome::Missing);
        }

        $similarity = $rule->similarity->compare($a, $b);
        $level = $rule->level($similarity);

        return new FieldScore($rule->field, FieldOutcome::Compared, $similarity, $level, $rule->levels[$level]->weight());
    }

    /**
     * Refuses a value longer than the bound before any similarity reads it.
     */
    private function guard(Record $record): void
    {
        foreach ($this->rules as $rule) {
            $value = $record->value($rule->field);

            if (null !== $value && mb_strlen($value, 'UTF-8') > $this->limits->valueLength) {
                throw InvalidRecord::because(\sprintf('the field "%s" of the record "%s" is longer than %d characters', $rule->field, $record->id, $this->limits->valueLength));
            }
        }
    }

    /**
     * The blocks of a scan, each the positions of its records in the order they were given.
     *
     * @param list<Record> $records
     *
     * @return array<string, list<int>>
     */
    private function blocks(array $records, bool $sensitive): array
    {
        if ([] === $this->blocking) {
            return ['*' => array_keys($records)];
        }

        $hidden = $sensitive ? [] : $this->sensitiveFields();
        $blocks = [];

        foreach ($records as $position => $record) {
            if ([] !== $hidden) {
                $record = new Record($record->id, array_diff_key($record->fields, $hidden));
            }

            foreach ($this->blocking as $index => $blocking) {
                foreach (array_unique($blocking->keys($record)) as $key) {
                    $blocks[$index.':'.$key][] = $position;
                }
            }
        }

        return $blocks;
    }

    /**
     * The sensitive fields the blocking keys name. It comes from the configuration alone: said from the records, it
     * would tell whether one of them has the field.
     *
     * @return list<string>
     */
    private function withheldFields(): array
    {
        $sensitive = $this->sensitiveFields();
        $withheld = [];

        foreach ($this->blocking as $blocking) {
            if (($blocking instanceof FieldValue || $blocking instanceof FieldPrefix) && isset($sensitive[$blocking->field])) {
                $withheld[$blocking->field] = $blocking->field;
            }
        }

        return array_values($withheld);
    }

    /**
     * @return array<string, Rule>
     */
    private function sensitiveFields(): array
    {
        $fields = [];

        foreach ($this->rules as $rule) {
            if ($rule->sensitive) {
                $fields[$rule->field] = $rule;
            }
        }

        return $fields;
    }

    private function isDismissed(string $left, string $right): bool
    {
        return $this->dismissed?->isDismissed($left, $right) ?? false;
    }

    /**
     * @param list<Comparison> $comparisons
     *
     * @return list<Comparison>
     */
    private function sorted(array $comparisons): array
    {
        usort($comparisons, static fn (Comparison $a, Comparison $b): int => [$b->score, $a->left, $a->right] <=> [$a->score, $b->left, $b->right]);

        return $comparisons;
    }
}
