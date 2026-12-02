<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use Phil\QaBundle\Domain\Model\Vote;
use Phil\QaBundle\Infrastructure\Doctrine\DoctrineQuestionRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineQuestionRepository::class)]
final class DoctrineQuestionRepositoryTest extends RepositoryContract
{
    private EntityManager $entityManager;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
    }

    #[Override]
    protected function store(): QuestionRepositoryInterface
    {
        return new DoctrineQuestionRepository($this->entityManager);
    }

    #[Override]
    protected function refresh(): void
    {
        $this->entityManager->clear();
    }

    public function testTheTables(): void
    {
        self::assertSame(
            ['phil_qa_question', 'phil_qa_answer', 'phil_qa_vote'],
            array_map(fn (string $class): string => $this->entityManager->getClassMetadata($class)->getTableName(), [Question::class, Answer::class, Vote::class]),
        );
    }

    public function testReassigningSavesWhatWasPendingFirst(): void
    {
        $question = new Question(self::Q1, 'course-1', 'bob', 'A question kept pending', 'Body.', $this->at('2026-12-01 10:00'));
        $this->entityManager->persist($question);

        self::assertSame(1, $this->store()->reassign('bob', 'ghost'));
        self::assertSame('ghost', $this->store()->find(self::Q1)?->author());
    }

    public function testNoQueryWithoutPostsToLookAmong(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('createQueryBuilder');

        self::assertSame([], new DoctrineQuestionRepository($entityManager)->votedAmong('cy', []));
    }
}
