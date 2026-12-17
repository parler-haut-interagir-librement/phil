<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Application;

use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\SecondFactors;
use Phil\IdentityProviderBundle\Domain\Encoding\Base32;
use Phil\IdentityProviderBundle\Domain\Model\Totp\TotpCredential;
use Phil\IdentityProviderBundle\Domain\Security\RecoveryCodes;
use Phil\IdentityProviderBundle\Domain\Totp\Totp;
use Phil\IdentityProviderBundle\Infrastructure\Console\SealTotpSecretsCommand;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemorySecondFactorRepository;
use Phil\IdentityProviderBundle\Infrastructure\Secret\KeyManagementSecretCipher;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\InterleavedFactors;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\RecordingCipher;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\KeyManagement\Test\InMemoryKms;

#[CoversClass(SecondFactors::class)]
#[CoversClass(SealTotpSecretsCommand::class)]
final class SecondFactorsTest extends TestCase
{
    public function testEnrolmentConfirmationAndCodes(): void
    {
        $services = new Services();
        $store = new InMemorySecondFactorRepository();
        $factors = new SecondFactors($store, new RecordingCipher(), new RecoveryCodes(str_repeat('k', 32)), $services->journal, $services->clock, 'Example');
        $account = $services->account();

        $first = $factors->enroll($account);
        $enrolment = $factors->enroll($account);
        self::assertNotSame($first['secret'], $enrolment['secret']);
        self::assertSame(32, \strlen($enrolment['secret']));
        self::assertStringStartsWith('otpauth://totp/Example:ada%40example.com?secret='.$enrolment['secret'].'&issuer=Example', $enrolment['uri']);
        self::assertSame('sealed.'.$enrolment['secret'], $store->totp($account->id())?->ciphertext());
        self::assertFalse($factors->hasTotp($account));

        $totp = Totp::fromBase32($enrolment['secret']);
        $now = $services->clock->now()->getTimestamp();
        self::assertFalse($factors->verifyTotp($account, $totp->at($now)));

        try {
            $factors->confirm($account, '000000');
            self::fail('Confirmed with a wrong code.');
        } catch (Refused $refused) {
            self::assertSame(['totp.invalid'], $refused->reasons);
        }

        $codes = $factors->confirm($account, $totp->at($now));
        self::assertCount(10, $codes);
        self::assertTrue($factors->hasTotp($account));
        self::assertSame(10, $factors->remainingRecoveryCodes($account));
        self::assertSame([IdentityEventType::TotpEnabled->value, IdentityEventType::RecoveryCodesGenerated->value], \array_slice($services->audit->actions(), -2));

        self::assertFalse($factors->verifyTotp($account, $totp->at($now)));
        $services->clock->modify('+30 seconds');
        self::assertTrue($factors->verifyTotp($account, $totp->at($now + 30)));
        self::assertFalse($factors->verifyTotp($account, $totp->at($now + 30)));

        foreach (['totp.already_enabled' => static fn (): array => $factors->enroll($account), 'totp.not_pending' => static fn (): array => $factors->confirm($account, $totp->at($now + 60))] as $reason => $operation) {
            try {
                $operation();
                self::fail($reason);
            } catch (Refused $refused) {
                self::assertSame([$reason], $refused->reasons);
            }
        }

        self::assertTrue($factors->useRecoveryCode($account, $codes[4]));
        self::assertFalse($factors->useRecoveryCode($account, $codes[4]));
        self::assertFalse($factors->useRecoveryCode($account, 'AAAAA-AAAAA'));
        self::assertSame(9, $factors->remainingRecoveryCodes($account));
        self::assertSame([IdentityEventType::RecoveryCodeUsed->value, $account->id(), ['remaining' => 9]], array_last($services->audit->records));

        $fresh = $factors->regenerateRecoveryCodes($account);
        self::assertSame(10, $factors->remainingRecoveryCodes($account));
        self::assertFalse($factors->useRecoveryCode($account, $codes[0]));
        self::assertTrue($factors->useRecoveryCode($account, $fresh[0]));

        $factors->disableTotp($account);
        self::assertFalse($factors->hasTotp($account));
        self::assertSame(0, $factors->remainingRecoveryCodes($account));
        self::assertNull($store->recoveryCodes($account->id()));
        self::assertSame(IdentityEventType::TotpDisabled->value, array_last($services->audit->actions()));
        $count = \count($services->audit->records);
        $factors->disableTotp($account);
        self::assertCount($count, $services->audit->records);
    }

    public function testAConfirmationWithoutRecoveryCodesAndAWindow(): void
    {
        $services = new Services();
        $factors = new SecondFactors(new InMemorySecondFactorRepository(), new RecordingCipher(), new RecoveryCodes(str_repeat('k', 32)), $services->journal, $services->clock, 'Example', 0);
        $account = $services->account();
        $totp = Totp::fromBase32($factors->enroll($account)['secret']);
        $now = $services->clock->now()->getTimestamp();

        try {
            $factors->confirm($account, $totp->at($now - 30), false);
            self::fail('Accepted a code outside a window of 0.');
        } catch (Refused $refused) {
            self::assertNotSame('', $refused->getMessage());
        }

        self::assertSame([], $factors->confirm($account, $totp->at($now), false));
        self::assertSame(0, $factors->remainingRecoveryCodes($account));
        self::assertFalse($factors->useRecoveryCode($account, 'AAAAA-AAAAA'));
        self::assertFalse($factors->verifyTotp($services->account('bob@example.com'), $totp->at($now)));
    }

    public function testASecretKeptInClearOpensNoCodeUntilItIsSealedAgain(): void
    {
        $services = new Services();
        $store = new InterleavedFactors();
        $kms = new InMemoryKms();
        $cipher = new KeyManagementSecretCipher($kms, $kms, 'identity');
        $factors = new SecondFactors($store, $cipher, new RecoveryCodes(str_repeat('k', 32)), $services->journal, $services->clock, 'Example');
        $now = $services->clock->now();
        $ada = $services->account();
        $secret = Totp::generateSecret();
        $confirmed = TotpCredential::enroll($ada->id(), 'plain.'.Base32::encode($secret), $now);
        $confirmed->accept(0, $now);

        $sealed = $cipher->seal('JBSWY3DPEHPK3PXP', 'totp:sealed');
        $store->save($confirmed, TotpCredential::enroll('removed', 'plain.JBSWY3DPEHPK3PXP', $now), TotpCredential::enroll('sealed', $sealed, $now), TotpCredential::enroll('pending', 'plain.JBSWY3DPEHPK3PXP', $now));
        $code = new Totp($secret)->at($now->getTimestamp());

        self::assertFalse($factors->verifyTotp($ada, $code), 'A secret in clear chose the codes.');

        $store->meanwhile = static function () use ($store, $now): void {
            $store->inner->remove(TotpCredential::enroll('removed', '', $now));
        };
        self::assertSame(2, $factors->sealSecretsKeptInClear());
        self::assertSame($sealed, $store->totp('sealed')?->ciphertext());
        self::assertNull($store->totp('removed'));
        self::assertSame('JBSWY3DPEHPK3PXP', $cipher->open((string) $store->totp('pending')?->ciphertext(), 'totp:pending'));
        self::assertTrue($cipher->isEncrypted((string) $store->totp($ada->id())?->ciphertext()));
        self::assertTrue($factors->verifyTotp($ada, $code));

        $store->save(TotpCredential::enroll('later', 'plain.JBSWY3DPEHPK3PXP', $now));
        $application = new Application();
        $application->addCommand(new SealTotpSecretsCommand($factors));

        $command = new CommandTester($application->find('phil:identity-provider:seal-totp-secrets'));
        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('TOTP secrets encrypted: 1.', $command->getDisplay());
        self::assertSame(0, $factors->sealSecretsKeptInClear());
    }

    public function testAnEnrolmentMeanwhileIsKeptAsItIs(): void
    {
        $services = new Services();
        $store = new InterleavedFactors();
        $kms = new InMemoryKms();
        $cipher = new KeyManagementSecretCipher($kms, $kms, 'identity');
        $factors = new SecondFactors($store, $cipher, new RecoveryCodes(str_repeat('k', 32)), $services->journal, $services->clock, 'Example');
        $now = $services->clock->now();
        $store->save(TotpCredential::enroll('ada', 'plain.JBSWY3DPEHPK3PXP', $now));
        $enrolled = $cipher->seal('KRSXG5CTMVRXEZLU', 'totp:ada');
        $store->meanwhile = static function () use ($store, $enrolled, $now): void {
            $store->inner->save(TotpCredential::enroll('ada', $enrolled, $now));
        };

        self::assertSame(0, $factors->sealSecretsKeptInClear());
        self::assertSame($enrolled, $store->totp('ada')?->ciphertext());
    }
}
