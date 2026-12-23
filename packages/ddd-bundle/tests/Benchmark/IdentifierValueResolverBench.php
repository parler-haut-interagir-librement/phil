<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Revs;
use Phil\DddBundle\Infrastructure\HttpKernel\IdentifierValueResolver;
use Phil\DddBundle\Tests\Unit\Fixture\Identifier\ExampleId;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * The resolver is asked about every argument of every controller, most of which are not identifiers.
 */
#[Revs(1000)]
#[Groups('ddd', 'http')]
final readonly class IdentifierValueResolverBench
{
    private IdentifierValueResolver $resolver;

    private Request $request;

    private ArgumentMetadata $identifier;

    private ArgumentMetadata $service;

    public function __construct()
    {
        $this->resolver = new IdentifierValueResolver();
        $this->request = new Request(attributes: ['order' => '0192f3c4-8a1e-7b2c-9d3e-4f5a6b7c8d9e']);
        $this->identifier = new ArgumentMetadata('order', ExampleId::class, false, false, null);
        $this->service = new ArgumentMetadata('request', Request::class, false, false, null);
    }

    public function benchIdentifier(): void
    {
        $this->resolver->resolve($this->request, $this->identifier);
    }

    public function benchAnotherArgument(): void
    {
        $this->resolver->resolve($this->request, $this->service);
    }
}
