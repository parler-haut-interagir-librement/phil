<?php

declare(strict_types=1);

namespace Phil\DddBundle\Domain\Attribute;

use Attribute;

/**
 * Marks an event another context listens to: a flat class of its own, apart from the domain events of its context.
 *
 * It often travels asynchronously, through the outbox, and is read later by code that does not share the context's
 * model. So it carries only what survives the trip: identifiers, scalars and `DateTimeImmutable`, or arrays of them,
 * with its own `eventId` and its `occurredAt` — never an object of the domain, an entity or a personal value. The
 * bundle's PHPStan extension checks that shape; the Deptrac rules of the application let another context reach it.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class IntegrationEvent
{
}
