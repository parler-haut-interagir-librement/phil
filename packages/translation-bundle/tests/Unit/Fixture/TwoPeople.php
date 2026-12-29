<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Tests\Unit\Fixture;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\TranslationBundle\Application\Glossaries;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationBundle\Domain\Model\SegmentRecord;
use Phil\TranslationBundle\Infrastructure\Doctrine\DoctrineSegmentRepository;
use Phil\TranslationBundle\Infrastructure\Memory\InMemoryTermRepository;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Memory\InMemoryStore;
use Phil\TranslationMemory\Memory\TranslationMemory;
use Phil\TranslationMemory\Segmentation\UjoSegmenter;
use Symfony\Component\Clock\MockClock;

/**
 * Two people on the same segments at the same moment: each has a connection and an entity manager of their own, as two
 * requests have. The document `page:1` has the text `p1/text`, which Alix translated by "Bonjour.".
 */
final readonly class TwoPeople
{
    public Translations $alix;

    public Translations $rose;

    public InMemoryStore $memory;

    /**
     * @param Closure(): Connection $connect
     */
    public function __construct(Closure $connect)
    {
        $this->memory = new InMemoryStore();
        $entityManager = $this->entityManager($connect());
        $tables = [$entityManager->getClassMetadata(SegmentRecord::class)];
        new SchemaTool($entityManager)->dropSchema($tables);
        new SchemaTool($entityManager)->createSchema($tables);

        $this->alix = $this->translations($entityManager, 'alix');
        $this->rose = $this->translations($this->entityManager($connect()), 'rose');
        $this->alix->prepare('page:1', new Sources()->documents['page:1']->content, LanguageTag::of('en'), LanguageTag::of('fr'));
        $this->alix->translate('page:1', LanguageTag::of('fr'), 'p1/text', 'Bonjour.');
    }

    private function translations(EntityManager $entityManager, string $person): Translations
    {
        return new Translations(new DoctrineSegmentRepository($entityManager), new TranslationMemory($this->memory), new Glossaries(new InMemoryTermRepository()), new UjoSegmenter(), new MockClock('2026-11-06 10:00:00 UTC'), translators: new Translators($person));
    }

    private function entityManager(Connection $connection): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        return new EntityManager($connection, $config);
    }
}
