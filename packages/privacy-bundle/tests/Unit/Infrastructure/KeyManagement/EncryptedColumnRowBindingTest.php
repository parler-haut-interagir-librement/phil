<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\KeyManagement;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Phil\PrivacyBundle\Tests\Unit\Infrastructure\KeyManagement\Fixture\Entity\Member;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\EncryptedType;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\EventListener\EncryptedColumnListener;
use Symfony\Component\KeyManagement\Envelope;
use Symfony\Component\KeyManagement\EnvelopeEncrypter;
use Symfony\Component\KeyManagement\Exception\DecryptionFailedException;
use Symfony\Component\KeyManagement\KeyLoader\InMemoryKeyLoader;
use Symfony\Component\KeyManagement\Local\SodiumKms;

/**
 * What #[Encrypted] of Symfony's KeyManagement component binds a value to, as doc/encrypted-columns.md describes it:
 * the key and the Doctrine type of its column, not the row that holds it.
 *
 * This characterises the component, not the bundle. If the component starts binding a value to its row,
 * testACiphertextCopiedToAnotherRowOfTheSameColumnDecrypts fails: the copied value then no longer decrypts, and the
 * section "A value is not bound to its row" of the doc must say so.
 */
#[CoversNothing]
final class EncryptedColumnRowBindingTest extends TestCase
{
    private EntityManager $entityManager;

    private EnvelopeEncrypter $envelopes;

    protected function setUp(): void
    {
        $keys = new InMemoryKeyLoader(['member.contact' => random_bytes(32), 'member.notes' => random_bytes(32)]);
        $envelopes = new EnvelopeEncrypter(new SodiumKms($keys));
        $this->envelopes = $envelopes;

        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([__DIR__.'/Fixture/Entity']));
        $config->enableNativeLazyObjects(true);
        $config->setTypeProvider(new TypeRegistry([
            'member_contact' => new EncryptedType(new StringType(), $envelopes, 'member.contact', 'string'),
            'member_notes' => new EncryptedType(new StringType(), $envelopes, 'member.notes', 'string'),
        ]));

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        $connection->executeStatement('CREATE TABLE member (id INTEGER PRIMARY KEY, phone BLOB NOT NULL, note BLOB NOT NULL)');

        $this->entityManager = new EntityManager($connection, $config);
        $this->entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new EncryptedColumnListener([
            'member.contact' => ['string' => 'member_contact'],
            'member.notes' => ['string' => 'member_notes'],
        ]));

        $this->entityManager->persist(new Member(1, '+15145550100', 'Allergic to peanuts'));
        $this->entityManager->persist(new Member(2, '+15145550199', 'Uses a wheelchair'));
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    public function testTheColumnsHoldNoClearValue(): void
    {
        $phones = $this->entityManager->getConnection()->fetchFirstColumn('SELECT phone FROM member ORDER BY id');

        self::assertCount(2, $phones);
        foreach ($phones as $phone) {
            self::assertIsString($phone);
            self::assertStringNotContainsString('+1514555', $phone);
        }
    }

    public function testACiphertextCopiedToAnotherRowOfTheSameColumnDecrypts(): void
    {
        // Whoever can write the table moves member 1's phone number to member 2, without any key.
        $this->entityManager->getConnection()->executeStatement('UPDATE member SET phone = (SELECT phone FROM member WHERE id = 1) WHERE id = 2');

        $member = $this->entityManager->find(Member::class, 2);

        // The component binds no row: the copy decrypts, and member 2 now reads member 1's number.
        // When the component binds a value to its row, this find() fails with a DecryptionFailedException
        // instead, and this test flips: assert that exception then, as the test of another key does.
        self::assertInstanceOf(Member::class, $member);
        self::assertSame('+15145550100', $member->phone);
        self::assertSame('Uses a wheelchair', $member->note);
    }

    public function testACiphertextCopiedToAColumnOfAnotherKeyDoesNotDecrypt(): void
    {
        $this->entityManager->getConnection()->executeStatement('UPDATE member SET note = phone WHERE id = 2');

        $this->expectException(DecryptionFailedException::class);

        $this->entityManager->find(Member::class, 2);
    }

    public function testAValueSealedWithItsRowAsAdditionalDataOpensInItsRowOnly(): void
    {
        // The remedy the doc gives: the table, the column and the row as additional authenticated data.
        $sealed = (string) $this->envelopes->encrypt('member.contact', '+15145550100', $this->row(1));

        self::assertSame('+15145550100', $this->envelopes->decrypt(Envelope::fromBytes($sealed), $this->row(1)));

        $this->expectException(DecryptionFailedException::class);

        $this->envelopes->decrypt(Envelope::fromBytes($sealed), $this->row(2));
    }

    private function row(int $id): string
    {
        return json_encode(['member', 'phone', $id], \JSON_THROW_ON_ERROR);
    }
}
