<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ContractsBundle\Application\Contracts;
use Phil\ContractsBundle\Domain\Signing\ContractStatus;
use Phil\ContractsBundle\Domain\Signing\Evidence;
use Phil\ContractsBundle\Domain\Signing\SignerDetails;
use Phil\ContractsBundle\PhilContractsBundle;
use Phil\ContractsBundle\Tests\Functional\App\RecordingListener;
use Phil\ContractsBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The bundle in an application: a contract drafted and sent in one request, signed by each signer in turn through the
 * links the events carry, stored by Doctrine, with its certificate; the daily command runs.
 */
#[CoversClass(PhilContractsBundle::class)]
final class ContractFlowTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testAContractIsDraftedSentSignedAndCertified(): void
    {
        $kernel = self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $listener = self::getContainer()->get(RecordingListener::class);
        self::assertInstanceOf(RecordingListener::class, $listener);
        $contracts = self::getContainer()->get(Contracts::class);
        self::assertInstanceOf(Contracts::class, $contracts);
        $now = new DateTimeImmutable();

        $contract = $contracts->draft('service', 'acme', ['client' => 'Ada & Co', 'provider' => 'Bob'], ['client' => new SignerDetails('Ada', 'ada@example.com'), 'provider' => new SignerDetails('Bob', 'bob@example.com')], $now);
        $contracts->send($contract->id, $now);
        $entityManager->flush();
        $entityManager->clear();

        self::assertSame('<p>Ada &amp; Co hires Bob.</p>', $contracts->open($listener->tokens['client'], $now)->contract->document);
        $contracts->sign($listener->tokens['client'], 'Ada', $contract->documentHash, Evidence::of('192.0.2.1', 'Firefox'), $now);
        $entityManager->flush();
        $contracts->sign($listener->tokens['provider'], 'Bob', $contract->documentHash, Evidence::none(), $now);
        $entityManager->flush();
        $entityManager->clear();

        self::assertSame([$contract->id], $listener->completed);
        self::assertSame(ContractStatus::InForce, $contracts->get($contract->id)->statusAt($now));
        self::assertSame(2, $contracts->get($contract->id)->templateVersion);
        self::assertCount(2, $contracts->certificate($contract->id, $now)->toArray()['signers']);

        $application = new Application($kernel);
        $tester = new CommandTester($application->find('phil:contracts:follow-up'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('0 signers reminded, 0 contracts expired, 0 endings told.', $tester->getDisplay());
    }
}
