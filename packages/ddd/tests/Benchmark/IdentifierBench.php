<?php

declare(strict_types=1);

namespace Phil\Ddd\Tests\Benchmark;

use Generator;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Ddd\Tests\Unit\Identifier\Fixture\ExampleId;
use Symfony\Component\Uid\UuidV7;

/**
 * An identifier is built for every identifier column of every hydrated row, every identifier of a request body and
 * every route placeholder: its construction is the hot path of the library.
 */
#[Revs(1000)]
#[Groups('ddd')]
final readonly class IdentifierBench
{
    private const string CANONICAL = '0192f3c4-8a1e-7b2c-9d3e-4f5a6b7c8d9e';

    private ExampleId $identifier;

    private ExampleId $same;

    private UuidV7 $uuid;

    public function __construct()
    {
        $this->identifier = ExampleId::fromString(self::CANONICAL);
        $this->same = ExampleId::fromString(self::CANONICAL);
        $this->uuid = new UuidV7(self::CANONICAL);
    }

    public function benchGenerate(): void
    {
        ExampleId::generate();
    }

    public function benchFromString(): void
    {
        ExampleId::fromString(self::CANONICAL);
    }

    /**
     * The floor of `benchFromString()`: symfony/uid alone, which validates the string as it builds the UUID.
     */
    public function benchUuidAlone(): void
    {
        new UuidV7(self::CANONICAL);
    }

    public function benchFromUuid(): void
    {
        ExampleId::fromUuid($this->uuid);
    }

    /**
     * @param array{value: string} $params
     */
    #[ParamProviders('refused')]
    public function benchRefused(array $params): void
    {
        try {
            ExampleId::fromString($params['value']);
        } catch (InvalidValue) {
        }
    }

    public function benchEquals(): void
    {
        $this->identifier->equals($this->same);
    }

    public function benchToString(): void
    {
        $this->identifier->toString();
    }

    /**
     * @return Generator<string, array{value: string}>
     */
    public function refused(): Generator
    {
        yield 'not a UUID' => ['value' => 'philippe'];
        yield 'a v4' => ['value' => '3f2504e0-4f89-41d3-9a0c-0305e82c3301'];
    }
}
