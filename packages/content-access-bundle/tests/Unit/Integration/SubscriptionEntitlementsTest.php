<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Unit\Integration;

use DateTimeImmutable;
use Phil\CommerceSubscriptionBundle\Application\FeatureAccess;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Domain\Model\Subscription;
use Phil\CommerceSubscriptionBundle\Domain\Offer\BillingUnit;
use Phil\CommerceSubscriptionBundle\Domain\Repository\OfferRepository;
use Phil\CommerceSubscriptionBundle\Domain\Repository\SubscriptionRepository;
use Phil\CommerceSubscriptionBundle\Domain\ValueObject\BillingPeriod;
use Phil\ContentAccess\AccessDecider;
use Phil\ContentAccess\Entitlement\Grant;
use Phil\ContentAccess\Viewer;
use Phil\ContentAccessBundle\Integration\CommerceSubscription\SubscriptionEntitlements;
use Phil\ContentAccessBundle\Integration\CommerceSubscription\SubscriptionEntitlementsPass;
use Phil\ContentAccessBundle\Tests\Fixtures\Policies;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(SubscriptionEntitlements::class)]
#[CoversClass(SubscriptionEntitlementsPass::class)]
final class SubscriptionEntitlementsTest extends TestCase
{
    public function testTheFeaturesOfASubscriptionAreGrantsSinceTheStartOfTheDayInUtc(): void
    {
        $clock = new MockClock('2026-11-28 22:30:00 America/Toronto');
        $grants = new SubscriptionEntitlements($this->features(['tier:gold', 'downloads']), $clock)->grantsOf('ada');

        self::assertSame(['tier:gold', 'downloads'], array_map(static fn (Grant $grant): string => $grant->feature, $grants));
        self::assertSame('2026-11-29T00:00:00+00:00', $grants[0]->since->format(\DATE_ATOM));
        self::assertNull($grants[0]->until);
        self::assertSame(SubscriptionEntitlements::SOURCE, $grants[0]->source);
        self::assertTrue($grants[1]->activeAt($clock->now()));
    }

    public function testAPersonWithoutSubscriptionHasNoGrant(): void
    {
        self::assertSame([], new SubscriptionEntitlements($this->features(['tier:gold']), new MockClock())->grantsOf('bob'));
    }

    public function testASubscriptionOpensARestrictedContentButNoOpeningBySeniority(): void
    {
        $clock = new MockClock('2026-11-28 10:00:00 UTC');
        $decider = new AccessDecider(new SubscriptionEntitlements($this->features(['tier:gold']), $clock), $clock);

        self::assertTrue($decider->decide(Policies::feature('tier:gold'), Viewer::member('ada'))->isGranted());
        self::assertFalse($decider->decide(Policies::feature('tier:gold'), Viewer::member('bob'))->isGranted());
    }

    public function testThePassKeepsTheSourceWhenTheSubscriptionsAreEnabled(): void
    {
        $container = new ContainerBuilder();
        $container->register(SubscriptionEntitlements::class);
        $container->register(FeatureAccess::class);

        new SubscriptionEntitlementsPass()->process($container);

        self::assertTrue($container->hasDefinition(SubscriptionEntitlements::class));
    }

    public function testThePassRemovesTheSourceWithoutTheSubscriptions(): void
    {
        $container = new ContainerBuilder();
        $container->register(SubscriptionEntitlements::class);

        new SubscriptionEntitlementsPass()->process($container);

        self::assertFalse($container->hasDefinition(SubscriptionEntitlements::class));
    }

    public function testThePassLeavesAContainerWithoutTheSource(): void
    {
        $container = new ContainerBuilder();
        $container->register(FeatureAccess::class);

        new SubscriptionEntitlementsPass()->process($container);

        self::assertFalse($container->hasDefinition(SubscriptionEntitlements::class));
        self::assertTrue($container->hasDefinition(FeatureAccess::class));
    }

    /**
     * @param list<string> $features the features of the offer `ada` subscribes to
     */
    private function features(array $features): FeatureAccess
    {
        $offer = Offer::create('gold', 'members', 0, 'Gold', Money::zero(Currency::of('CAD')), BillingPeriod::of(BillingUnit::Month), 0, 'digital', $features);
        $subscription = Subscription::start($offer, 'ada', new DateTimeImmutable('2026-01-01 UTC'));
        $subscriptions = self::createStub(SubscriptionRepository::class);
        $subscriptions->method('forSubscribers')->willReturnCallback(static fn (array $subscribers): array => \in_array('ada', $subscribers, true) ? [$subscription] : []);
        $offers = self::createStub(OfferRepository::class);
        $offers->method('findByCodes')->willReturnCallback(static fn (array $codes): array => \in_array('gold', $codes, true) ? ['gold' => $offer] : []);

        return new FeatureAccess($subscriptions, $offers);
    }
}
