<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Tools\DsnParser;
use Phil\PrivacyBundle\Application\Anonymization\AnonymizationRun;
use Phil\PrivacyBundle\Domain\Anonymization\AnonymizationPlan;
use Phil\PrivacyBundle\Domain\Anonymization\AnonymizerOptions;
use Phil\PrivacyBundle\Domain\Anonymization\Anonymizers;
use Phil\PrivacyBundle\Domain\Anonymization\ColumnRule;
use Phil\PrivacyBundle\Domain\Anonymization\Locale\LocalePacks;
use Phil\PrivacyBundle\Infrastructure\Database\DbalAnonymizationTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A `bytea` of PostgreSQL comes as a stream, in a column to anonymize and in a key.
 */
#[CoversClass(DbalAnonymizationTarget::class)]
final class PostgreSqlAnonymizationTest extends TestCase
{
    public function testABinaryColumnIsAnonymizedAndABinaryKeyFindsItsRow(): void
    {
        $url = getenv('PHIL_TEST_POSTGRESQL_URL');

        if (false === $url || '' === $url) {
            self::markTestSkipped('PHIL_TEST_POSTGRESQL_URL is not set.');
        }

        $connection = DriverManager::getConnection(new DsnParser(['postgresql' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql'])->parse($url));
        $connection->executeStatement('DROP TABLE IF EXISTS phil_privacy_binary_test');
        $connection->executeStatement('CREATE TABLE phil_privacy_binary_test (id BYTEA PRIMARY KEY, photo BYTEA NULL, phone BYTEA NULL)');

        try {
            foreach (["\x00\\1", "\xFF'2"] as $id) {
                $connection->insert('phil_privacy_binary_test', ['id' => $id, 'photo' => 'Ada', 'phone' => '514 555-0101'], ['id' => ParameterType::BINARY, 'photo' => ParameterType::BINARY, 'phone' => ParameterType::BINARY]);
            }

            $report = new AnonymizationRun(Anonymizers::builtIn(), LocalePacks::builtIn())->run(new AnonymizationPlan([
                new ColumnRule('phil_privacy_binary_test', 'photo', 'null', new AnonymizerOptions(), 'test'),
                new ColumnRule('phil_privacy_binary_test', 'phone', 'hash', new AnonymizerOptions(), 'test'),
            ]), new DbalAnonymizationTarget($connection, 1), 1, 'salt');

            self::assertSame(['phil_privacy_binary_test' => 2], $report->rows);
            self::assertSame([[null, hash_hmac('sha256', '514 555-0101', 'salt')], [null, hash_hmac('sha256', '514 555-0101', 'salt')]], $connection->fetchAllNumeric("SELECT photo, convert_from(phone, 'UTF8') FROM phil_privacy_binary_test"));
        } finally {
            $connection->executeStatement('DROP TABLE phil_privacy_binary_test');
        }
    }
}
