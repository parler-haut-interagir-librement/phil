<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Functional;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceSubscriptionBundle\Application\Contract\OrganizationMembership;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionRenewed;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionEnding;
use Phil\MembershipBundle\Application\Memberships;
use Phil\MembershipBundle\Application\Standing;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Phil\MembershipBundle\Domain\Membership\MembershipStatus;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\PhilMembershipBundle;
use Phil\MembershipBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The bundle in an application: a subscription's paid period grants a membership stored by Doctrine, its member card
 * answers at its address, an attached member belongs to the holder, and the end of the subscription cancels it.
 */
#[CoversClass(PhilMembershipBundle::class)]
final class MembershipFlowTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testASubscriptionPaysAMembershipWhoseCardAnswers(): void
    {
        $kernel = self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $now = new DateTimeImmutable('now', new DateTimeZone('America/Toronto'));

        $dispatcher->dispatch(new SubscriptionRenewed('sub-1', 'acme', 'family-yearly', 1, $now->modify('+1 year'), 'A-1', $now));
        $entityManager->flush();
        $entityManager->clear();

        $repository = self::getContainer()->get(MembershipRepository::class);
        self::assertInstanceOf(MembershipRepository::class, $repository);
        $membership = $repository->heldBy('acme')[0];
        $memberships = self::getContainer()->get(Memberships::class);
        self::assertInstanceOf(Memberships::class, $memberships);
        $memberships->attach($membership->id, 'bob', $now);
        $entityManager->flush();

        $organizations = self::getContainer()->get(OrganizationMembership::class);
        self::assertInstanceOf(OrganizationMembership::class, $organizations);
        self::assertSame(['acme'], $organizations->organizationsOf('bob'));

        $response = $kernel->handle(Request::create('/membership/card/'.$membership->cardCode), HttpKernelInterface::MAIN_REQUEST, false);

        self::assertSame(200, $response->getStatusCode());
        $card = json_decode((string) $response->getContent(), true);
        self::assertIsArray($card);
        self::assertSame('new', $card['status']);
        self::assertSame(404, $kernel->handle(Request::create('/membership/card/'.str_repeat('0', 32)), HttpKernelInterface::MAIN_REQUEST, false)->getStatusCode());
        self::assertSame(404, $kernel->handle(Request::create('/membership/card/nope'), HttpKernelInterface::MAIN_REQUEST, true)->getStatusCode());

        $dispatcher->dispatch(new SubscriptionEnded('sub-1', 'acme', 'family-yearly', SubscriptionEnding::Cancelled, $now));
        $entityManager->flush();

        $standing = self::getContainer()->get(Standing::class);
        self::assertInstanceOf(Standing::class, $standing);
        self::assertSame(MembershipStatus::Cancelled, $standing->statusOf('acme', $now->modify('+1 second')));
        self::assertSame(0, $standing->countMembers($now->modify('+1 second')));

        // The command flushes on its own. An anniversary level ends in ten days whatever the day the test runs.
        $memberships->grant('dee', 'personal', Source::manual(), $now->modify('-1 year +10 days'));
        $entityManager->flush();
        $command = new CommandTester(new Application($kernel)->find('phil:membership:remind-renewals'));

        foreach (['1 renewal reminder dispatched.', '0 renewal reminders dispatched.'] as $said) {
            self::assertSame(0, $command->execute([]));
            self::assertStringContainsString($said, $command->getDisplay());
            $entityManager->clear();
        }
    }
}
