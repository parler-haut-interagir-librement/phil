<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\FollowBundle\PhilFollowBundle;
use Phil\NotificationsBundle\PhilNotificationsBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Phil\UserBlocksBundle\PhilUserBlocksBundle;
use Phil\UserListsBundle\PhilUserListsBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;

return [
    FrameworkBundle::class => ['all' => true],
    SecurityBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    PhilPrivacyBundle::class => ['full' => true],
    PhilUserBlocksBundle::class => ['full' => true],
    PhilNotificationsBundle::class => ['full' => true],
    PhilFollowBundle::class => ['full' => true],
    PhilUserListsBundle::class => ['all' => true],
];
