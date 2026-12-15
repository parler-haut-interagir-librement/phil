<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application\Rules;

use Phil\Rules\Exception\RulesException;
use Phil\Rules\Json\RuleReader;
use Phil\Rules\Json\RuleWriter;
use Phil\Rules\Limits;
use Phil\Rules\Rule;
use Phil\Rules\Type\ConditionTypes;

/**
 * Reads and writes the stored conditions of the catalogue's rules, with the condition types a site allows: the
 * built-in comparisons of `phil/rules`, and those an application adds.
 *
 * A stored rule is read once until `reset()`: a cart re-priced on each change parses each book's condition once.
 */
final class SaleConditions
{
    /** The rules kept read; past it the cache starts over, so that conditions submitted one by one never grow it. */
    public const int MAX_READ = 1_000;

    private readonly RuleReader $reader;

    private readonly RuleWriter $writer;

    /** @var array<string, Rule> by stored JSON */
    private array $read = [];

    public function __construct(?ConditionTypes $types = null, Limits $limits = new Limits())
    {
        $this->reader = new RuleReader($types ?? ConditionTypes::builtIn(), $limits);
        $this->writer = new RuleWriter();
    }

    /**
     * The rule of a stored or submitted condition.
     *
     * @throws RulesException when the JSON is no rule, names an unknown type or passes a limit
     */
    public function read(string $json): Rule
    {
        if (isset($this->read[$json])) {
            return $this->read[$json];
        }

        if (\count($this->read) >= self::MAX_READ) {
            $this->read = [];
        }

        return $this->read[$json] = $this->reader->fromJson($json);
    }

    /**
     * The canonical JSON a rule is stored as: the same rule always writes the same bytes.
     */
    public function write(Rule $rule): string
    {
        return $this->writer->toJson($rule);
    }

    /**
     * Checks a submitted condition and gives it back canonical, ready to store.
     *
     * @throws RulesException
     */
    public function canonical(string $json): string
    {
        return $this->write($this->reader->fromJson($json));
    }

    public function reset(): void
    {
        $this->read = [];
    }
}
