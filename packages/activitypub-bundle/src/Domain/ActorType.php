<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain;

/**
 * The actor types of ActivityStreams: a member is a Person, a group, section or tag a Group (as Lemmy and Mbin read
 * them), a robot a Service, the site itself an Application.
 */
enum ActorType: string
{
    case Person = 'Person';
    case Group = 'Group';
    case Service = 'Service';
    case Application = 'Application';
    case Organization = 'Organization';
}
