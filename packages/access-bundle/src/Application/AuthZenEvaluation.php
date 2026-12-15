<?php

declare(strict_types=1);

namespace Phil\AccessBundle\Application;

use Phil\AccessBundle\Domain\Exception\InvalidAccess;
use Phil\Resource\InvalidResource;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Exception\InvalidRelation;
use Phil\ResourcePermissions\Subject;

/**
 * An access evaluation in the shape of OpenID AuthZEN Authorization API 1.0 (section 6): subject, action, resource
 * and context in, `decision` out, for a site that answers a policy enforcement point in that shape.
 *
 * The subject is the one named, never the request's, so an endpoint built on it serves trusted callers only. The
 * tuples alone decide: `context` and the `properties` of the subject, the action and the resource are read for their
 * type, never for a decision. The response carries no reason, which would tell an untrusted caller why it was refused.
 */
final readonly class AuthZenEvaluation
{
    public function __construct(
        private ItemAccess $access,
    ) {
    }

    /**
     * @param array<mixed> $request the decoded JSON of an access evaluation request
     *
     * @return array{decision: bool}
     *
     * @throws InvalidAccess when the request is not an evaluation request or names an unknown action
     */
    public function evaluate(array $request): array
    {
        [$subjectType, $subjectId] = self::strings($request, 'subject', ['type', 'id']);
        [$action] = self::strings($request, 'action', ['name']);
        [$resourceType, $resourceId] = self::strings($request, 'resource', ['type', 'id']);

        if (\array_key_exists('context', $request) && !\is_array($request['context'])) {
            throw InvalidAccess::because('The "context" of an evaluation request is an object.');
        }

        try {
            $subject = Subject::of(ResourceReference::of($subjectType, $subjectId));
            $resource = ResourceReference::of($resourceType, $resourceId);
        } catch (InvalidResource|InvalidRelation $invalid) {
            throw new InvalidAccess($invalid->getMessage(), previous: $invalid);
        }

        return ['decision' => $this->access->allows($subject, $action, $resource)];
    }

    /**
     * The `$fields` of the object `$key` of the request, each a string; its `properties`, if any, an object.
     *
     * @param array<mixed>           $request
     * @param non-empty-list<string> $fields
     *
     * @return non-empty-list<string>
     */
    private static function strings(array $request, string $key, array $fields): array
    {
        $entity = $request[$key] ?? null;

        if (!\is_array($entity)) {
            throw InvalidAccess::because(\sprintf('An evaluation request has a "%s" object.', $key));
        }

        if (\array_key_exists('properties', $entity) && !\is_array($entity['properties'])) {
            throw InvalidAccess::because(\sprintf('The "properties" of the "%s" of an evaluation request is an object.', $key));
        }

        return array_map(static function (string $field) use ($entity, $key): string {
            $value = $entity[$field] ?? null;

            if (!\is_string($value)) {
                throw InvalidAccess::because(\sprintf('The "%s" of an evaluation request has the string "%s".', $key, $field));
            }

            return $value;
        }, $fields);
    }
}
