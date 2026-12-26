<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommerceSubscriptionBundle\PhilCommerceSubscriptionBundle;
use Phil\DonationsBundle\PhilDonationsBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;

// Each environment is an application without one of the optional parts; `test` has them all, `bare` none but the queue.
return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    PhilDonationsBundle::class => ['all' => true],
    PhilCommerceBundle::class => ['all' => true, 'no_commerce' => false, 'bare' => false],
    PhilCommerceSubscriptionBundle::class => ['all' => true, 'no_commerce' => false, 'no_subscriptions' => false, 'no_messenger' => false, 'bare' => false],
    TwigBundle::class => ['all' => true],
    PhilPrivacyBundle::class => ['all' => true, 'no_privacy' => false, 'no_messenger' => false, 'bare' => false],
];
