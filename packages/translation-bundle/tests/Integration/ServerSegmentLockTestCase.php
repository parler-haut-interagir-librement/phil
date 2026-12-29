<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Phil\TranslationBundle\Application\Exception\SegmentChanged;
use Phil\TranslationBundle\Application\ShownSegment;
use Phil\TranslationBundle\Domain\Model\SegmentRecord;
use Phil\TranslationBundle\Infrastructure\Doctrine\DoctrineSegmentRepository;
use Phil\TranslationBundle\Tests\Unit\Fixture\TwoPeople;
use Phil\TranslationMemory\LanguageTag;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Two people on one segment, each with a connection of their own to a real server read from the environment.
 */
abstract class ServerSegmentLockTestCase extends TestCase
{
    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    /**
     * The statement that makes a connection give up at once on a row held by another.
     */
    abstract protected function impatience(): string;

    public function testAnApprovalComparesTheRowAsItIsNow(): void
    {
        $people = new TwoPeople($this->connect(...));
        $fr = LanguageTag::of('fr');
        $shown = ShownSegment::of($people->rose->segment('page:1', $fr, 'p1/text'));
        $people->alix->translate('page:1', $fr, 'p1/text', 'Salut.');

        try {
            $people->rose->review('page:1', $fr, 'p1/text', $shown);
            self::fail('A text that Rose never read was approved.');
        } catch (SegmentChanged) {
            self::assertSame([['Salut.', 'translated']], $this->connect()->fetchAllNumeric('SELECT target, state FROM phil_translation_segment WHERE segment_key = ?', ['p1/text']));
        }
    }

    /**
     * Between the comparison and the write, nobody else writes the row.
     */
    public function testNobodyWritesTheRowMeanwhile(): void
    {
        $people = new TwoPeople($this->connect(...));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $repository = new DoctrineSegmentRepository(new EntityManager($this->connect(), $config));

        $refused = $repository->locked('page:1', LanguageTag::of('fr'), 'p1/text', static function (?SegmentRecord $record) use ($people): bool {
            self::assertSame('Bonjour.', $record?->segment()->target);

            try {
                $people->alix->translate('page:1', LanguageTag::of('fr'), 'p1/text', 'Salut.');
            } catch (Throwable $throwable) {
                return $throwable instanceof DriverException;
            }

            return false;
        });

        self::assertTrue($refused, 'The row was written while it was held.');
        self::assertSame('Salut.', $people->rose->translate('page:1', LanguageTag::of('fr'), 'p1/text', 'Salut.')->target);
    }

    private function connect(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $connection->executeStatement($this->impatience());

        return $connection;
    }
}
