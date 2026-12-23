<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Benchmark;

use Generator;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\DddBundle\Infrastructure\Serializer\IdentifierNormalizer;
use Phil\DddBundle\Tests\Unit\Fixture\Identifier\ExampleId;
use Symfony\Component\Serializer\Serializer;

/**
 * The normalizer runs for every identifier of a request body and of a response. It is measured through the
 * Serializer as well, which keeps the answer of `supportsDenormalization()` for each type.
 */
#[BeforeMethods('setUp')]
#[Revs(50)]
#[Groups('ddd', 'serializer')]
final class IdentifierNormalizerBench
{
    private readonly IdentifierNormalizer $normalizer;

    private readonly Serializer $serializer;

    /**
     * @var list<ExampleId>
     */
    private array $identifiers = [];

    /**
     * @var list<string>
     */
    private array $canonical = [];

    public function __construct()
    {
        $this->normalizer = new IdentifierNormalizer();
        $this->serializer = new Serializer([new IdentifierNormalizer()]);
    }

    public function setUp(): void
    {
        for ($i = 0; $i < 100; ++$i) {
            $identifier = ExampleId::generate();
            $this->identifiers[] = $identifier;
            $this->canonical[] = $identifier->toString();
        }
    }

    /**
     * @param array{values: int} $params
     */
    #[ParamProviders('values')]
    public function benchNormalize(array $params): void
    {
        for ($i = 0; $i < $params['values']; ++$i) {
            $this->serializer->normalize($this->identifiers[$i]);
        }
    }

    /**
     * @param array{values: int} $params
     */
    #[ParamProviders('values')]
    public function benchDenormalize(array $params): void
    {
        for ($i = 0; $i < $params['values']; ++$i) {
            $this->serializer->denormalize($this->canonical[$i], ExampleId::class);
        }
    }

    /**
     * @param array{values: int} $params
     */
    #[ParamProviders('values')]
    public function benchDenormalizeAlone(array $params): void
    {
        for ($i = 0; $i < $params['values']; ++$i) {
            $this->normalizer->denormalize($this->canonical[$i], ExampleId::class);
        }
    }

    /**
     * The check of the class alone, to tell its share of a denormalization.
     *
     * @param array{values: int} $params
     */
    #[ParamProviders('values')]
    public function benchSupportsDenormalization(array $params): void
    {
        for ($i = 0; $i < $params['values']; ++$i) {
            $this->normalizer->supportsDenormalization($this->canonical[$i], ExampleId::class);
        }
    }

    /**
     * @return Generator<string, array{values: int}>
     */
    public function values(): Generator
    {
        yield '1 value' => ['values' => 1];
        yield '100 values' => ['values' => 100];
    }
}
