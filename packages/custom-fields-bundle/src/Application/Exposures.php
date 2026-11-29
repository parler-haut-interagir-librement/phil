<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Application;

use Phil\CustomFields\Audience;
use Phil\CustomFields\Exposure;
use Phil\CustomFields\PermissionCheckerInterface;

/**
 * The exposure of the person of the request for the audience a page asks for. The staff audience is granted only to
 * whoever holds the staff permission: a page that asks for it for anyone else gets the public audience, so that an
 * internal field never reaches a member through a form or a template that forgot to check.
 */
final readonly class Exposures
{
    /**
     * @param ?string $staffPermission the permission of the staff audience — a role, a voter attribute —; `null` lets
     *                                 every page choose its audience
     */
    public function __construct(
        private PermissionCheckerInterface $permissions,
        private ?string $staffPermission = 'ROLE_ADMIN',
    ) {
    }

    /**
     * The audience the person of the request gets when a page asks for this one.
     */
    public function audience(Audience $asked): Audience
    {
        if (Audience::Staff !== $asked || null === $this->staffPermission || $this->permissions->isGranted($this->staffPermission)) {
            return $asked;
        }

        return Audience::Public;
    }

    public function for(Audience $asked): Exposure
    {
        return new Exposure($this->permissions, $this->audience($asked));
    }
}
