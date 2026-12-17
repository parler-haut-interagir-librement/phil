<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Domain;

use Phil\ContractsBundle\Domain\Exception\ContractRefused;
use Phil\ContractsBundle\Domain\Model\Signer;
use Phil\ContractsBundle\Domain\Signing\Evidence;
use Phil\ContractsBundle\Domain\Signing\SignerDetails;
use Phil\ContractsBundle\Domain\Signing\SigningToken;
use Phil\ContractsBundle\Tests\Unit\Support\InMemoryContracts;
use Phil\ContractsBundle\Tests\Unit\Support\Templates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Signer::class)]
#[CoversClass(ContractRefused::class)]
final class SignerTest extends TestCase
{
    public function testASignerKeepsTheirDetailsAndPlace(): void
    {
        $signer = $this->signer();

        self::assertSame(['c-1', 2, 'client', 'Ada', 'ada@example.com', 'user-ada'], [$signer->contractId, $signer->position, $signer->role, $signer->name, $signer->email, $signer->reference]);
        self::assertFalse($signer->hasLink());
        self::assertFalse($signer->hasSigned());
        self::assertSame([null, null, null, null, null, null, null, null, null], [$signer->requestedAt(), $signer->openedAt(), $signer->signedAt(), $signer->signedName(), $signer->signedHash(), $signer->declinedAt(), $signer->declineReason(), $signer->ip(), $signer->userAgent()]);
    }

    public function testANewLinkReplacesThePreviousOne(): void
    {
        $signer = $this->signer();
        $repository = new InMemoryContracts();
        $repository->addSigner($signer);

        $first = SigningToken::generate();
        $second = SigningToken::generate();

        $signer->issue($first, Templates::at('2026-01-02'));
        self::assertTrue($signer->hasLink());
        self::assertSame($signer, $repository->signerByTokenHash($first->hash()));

        $signer->issue($second, Templates::at('2026-01-09'));
        self::assertNull($repository->signerByTokenHash($first->hash()));
        self::assertSame($signer, $repository->signerByTokenHash($second->hash()));
        self::assertEquals(Templates::at('2026-01-09'), $signer->requestedAt());

        $signer->revoke();
        self::assertFalse($signer->hasLink());
    }

    public function testOnlyTheFirstOpeningCounts(): void
    {
        $signer = $this->signer();

        self::assertTrue($signer->open(Templates::at('2026-01-03')));
        self::assertFalse($signer->open(Templates::at('2026-01-04')));
        self::assertEquals(Templates::at('2026-01-03'), $signer->openedAt());
    }

    public function testSigningKeepsTheNameTheHashAndTheEvidenceAndClosesTheLink(): void
    {
        $signer = $this->signer();
        $signer->issue(SigningToken::generate(), Templates::at('2026-01-02'));
        $signer->sign(str_repeat('é', 255), 'hash', Evidence::of('192.0.2.1', 'Firefox'), Templates::at('2026-01-03'));

        self::assertTrue($signer->hasSigned());
        self::assertFalse($signer->hasLink());
        self::assertSame([str_repeat('é', 255), 'hash', '192.0.2.1', 'Firefox'], [$signer->signedName(), $signer->signedHash(), $signer->ip(), $signer->userAgent()]);
        self::assertEquals(Templates::at('2026-01-03'), $signer->signedAt());
    }

    public function testASignatureIsANameOf1To255Characters(): void
    {
        foreach (["\t", str_repeat('é', 256)] as $name) {
            try {
                $this->signer()->sign($name, 'hash', Evidence::none(), Templates::at('2026-01-03'));
                self::fail('The signature was accepted.');
            } catch (ContractRefused $refused) {
                self::assertSame('A signature is the full name of the signer, typed, of 1 to 255 characters.', $refused->getMessage());
            }
        }
    }

    public function testDecliningKeepsTheReasonAndTheEvidenceAndClosesTheLink(): void
    {
        $signer = $this->signer();
        $signer->issue(SigningToken::generate(), Templates::at('2026-01-02'));
        $signer->decline(str_repeat('é', 255), Evidence::of('192.0.2.1', null), Templates::at('2026-01-03'));

        self::assertFalse($signer->hasLink());
        self::assertFalse($signer->hasSigned());
        self::assertSame([str_repeat('é', 255), '192.0.2.1'], [$signer->declineReason(), $signer->ip()]);
        self::assertEquals(Templates::at('2026-01-03'), $signer->declinedAt());

        $silent = $this->signer();
        $silent->decline(null, Evidence::none(), Templates::at('2026-01-03'));
        self::assertNull($silent->declineReason());
    }

    public function testAReasonIs1To255Characters(): void
    {
        foreach ([' ', str_repeat('é', 256)] as $reason) {
            try {
                $this->signer()->decline($reason, Evidence::none(), Templates::at('2026-01-03'));
                self::fail('The reason was accepted.');
            } catch (ContractRefused $refused) {
                self::assertSame('A reason is 1 to 255 characters.', $refused->getMessage());
            }
        }
    }

    private function signer(): Signer
    {
        return Signer::of('c-1', 2, 'client', new SignerDetails('Ada', 'ada@example.com', 'user-ada'));
    }
}
