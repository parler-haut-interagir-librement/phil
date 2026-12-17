<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Phil\IdentityProviderBundle\Domain\Model\Totp\TotpCredential;
use Phil\IdentityProviderBundle\Domain\Totp\Totp;
use Phil\IdentityProviderBundle\Infrastructure\Console\SealTotpSecretsCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The TOTP secret as the database holds it: read from the column itself, not through the cipher that would open it.
 */
#[CoversClass(SealTotpSecretsCommand::class)]
final class TotpSecretAtRestTest extends FunctionalTestCase
{
    public function testTheColumnHoldsTheSecretEncryptedAndTheSecretsKeptInClearAreEncryptedByTheCommand(): void
    {
        $this->account();
        $this->signIn();
        $crawler = $this->client->request('GET', '/account/two-factor');
        self::assertResponseIsSuccessful();
        $secret = $crawler->filter('code')->first()->text();

        $stored = $this->column();
        self::assertStringStartsWith('kms.', $stored);
        self::assertStringNotContainsString($secret, $stored);

        $connection = $this->service(EntityManagerInterface::class, 'doctrine.orm.entity_manager')->getConnection();
        $connection->executeStatement('UPDATE '.TotpCredential::TABLE.' SET secret = ?', ['plain.'.$secret]);

        $command = new CommandTester(new Application(self::$kernel ?? self::bootKernel())->find('phil:identity-provider:seal-totp-secrets'));
        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('TOTP secrets encrypted: 1.', $command->getDisplay());
        self::assertStringStartsWith('kms.', $this->column());
        self::assertStringNotContainsString($secret, $this->column());

        $this->client->submit($crawler->selectButton('Confirm')->form(['code' => Totp::fromBase32($secret)->at(time())]));
        self::assertResponseIsSuccessful();
    }

    private function column(): string
    {
        $value = $this->service(EntityManagerInterface::class, 'doctrine.orm.entity_manager')->getConnection()->fetchOne('SELECT secret FROM '.TotpCredential::TABLE);
        self::assertIsString($value);

        return $value;
    }
}
