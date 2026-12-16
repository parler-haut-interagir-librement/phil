<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Tests\Unit;

use Phil\FraudSignals\Digester;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\IpAddress;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\VelocityKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Digester::class)]
#[CoversClass(IpAddress::class)]
#[CoversClass(InvalidConfiguration::class)]
final class DigesterTest extends TestCase
{
    private const string SECRET = 'a secret of at least thirty-two bytes';

    public function testTheSecretHoldsAtLeastThirtyTwoBytes(): void
    {
        new Digester(str_repeat('s', 32));

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessageIs('The secret of the digests holds at least 32 bytes.');

        new Digester(str_repeat('s', 31));
    }

    public function testADigestIsAnHmacSeparatedByKey(): void
    {
        $digester = new Digester(self::SECRET);
        $submission = Submission::order(email: 'ana@example.org', paymentFingerprint: 'ana@example.org');

        self::assertSame($this->hmac('email'."\0".'ana@example.org'), $digester->digest(VelocityKey::Email, $submission));
        self::assertSame($this->hmac('payment-fingerprint'."\0".'ana@example.org'), $digester->digest(VelocityKey::PaymentFingerprint, $submission));
        self::assertNotSame(
            $digester->digest(VelocityKey::Email, $submission),
            new Digester(self::SECRET.'!')->digest(VelocityKey::Email, $submission),
        );
    }

    public function testAMissingFactHasNoDigest(): void
    {
        $digester = new Digester(self::SECRET);

        foreach (VelocityKey::cases() as $key) {
            self::assertNull($digester->digest($key, Submission::order()));
        }
    }

    public function testAnEmailIsLowercasedWithoutItsTag(): void
    {
        $digester = new Digester(self::SECRET);
        $expected = $this->hmac('email'."\0".'ana@example.org');

        self::assertSame($expected, $digester->digest(VelocityKey::Email, Submission::order(email: 'Ana+Shop@Example.ORG')));
        self::assertSame($expected, $digester->digest(VelocityKey::Email, Submission::order(email: 'ana+a+b@example.org')));
        self::assertSame(
            $this->hmac('email'."\0".'+ana@example.org'),
            $digester->digest(VelocityKey::Email, Submission::order(email: '+ana@example.org')),
        );
        self::assertSame(
            $this->hmac('email'."\0".'ana@b@example.org'),
            $digester->digest(VelocityKey::Email, Submission::order(email: 'ana@b+c@example.org')),
        );
        self::assertSame(
            $this->hmac('email'."\0".'élodie@exemple.fr'),
            $digester->digest(VelocityKey::Email, Submission::order(email: 'ÉLODIE@exemple.fr')),
        );
    }

    public function testAnAddressIsFolded(): void
    {
        $digester = new Digester(self::SECRET);
        $expected = $this->hmac('shipping-address'."\0".'12 rue ste anne');

        self::assertSame($expected, $digester->digest(VelocityKey::ShippingAddress, Submission::order(shippingAddress: '12, Rue  Ste-Anne.')));
        self::assertSame($expected, $digester->digest(VelocityKey::ShippingAddress, Submission::order(shippingAddress: "#12\nrue ste anne")));
        self::assertSame(
            self::hmac('shipping-address'."\0".'3 allée de l école'),
            $digester->digest(VelocityKey::ShippingAddress, Submission::order(shippingAddress: "3, ALLÉE DE L'ÉCOLE")),
        );
    }

    public function testAnIpCountsByItsNetwork(): void
    {
        $digester = new Digester(self::SECRET);

        self::assertSame(
            $this->hmac('ip-network'."\0".'203.0.113.0/24'),
            $digester->digest(VelocityKey::IpNetwork, Submission::order(ip: '203.0.113.200')),
        );
        self::assertSame(
            $this->hmac('ip-network'."\0".'203.0.113.0/24'),
            $digester->digest(VelocityKey::IpNetwork, Submission::order(ip: '::ffff:203.0.113.9')),
        );
        self::assertSame(
            $this->hmac('ip-network'."\0".'2001:db8:1:2::/64'),
            $digester->digest(VelocityKey::IpNetwork, Submission::order(ip: '2001:db8:1:2:aaaa:bbbb:cccc:dddd')),
        );
    }

    private function hmac(string $data): string
    {
        return hash_hmac('sha256', $data, hash_hkdf('sha256', self::SECRET, 32, 'phil_fraud_signals.velocity'));
    }
}
