<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Definition\Accommodation;
use Phil\Assessment\Definition\Assessment;
use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Interaction\TrueFalseInteraction;
use Phil\Assessment\Question\Question;
use Phil\Assessment\Question\Stimulus;
use Phil\AssessmentBundle\Domain\Model\StoredAttempt;
use Phil\AssessmentBundle\Infrastructure\Doctrine\AssessmentSchemaListener;
use Phil\AssessmentBundle\Infrastructure\Doctrine\AssessmentTables;
use Phil\AssessmentBundle\Infrastructure\Doctrine\DbalAssessmentRepository;
use Phil\AssessmentBundle\Infrastructure\Doctrine\DbalAttemptRepository;
use Phil\AssessmentBundle\Infrastructure\Doctrine\DbalQuestionBankRepository;
use Phil\AssessmentBundle\Infrastructure\Doctrine\Json;
use Phil\AssessmentBundle\Tests\Fixtures\Documents;
use Phil\AssessmentBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbalQuestionBankRepository::class)]
#[CoversClass(DbalAssessmentRepository::class)]
#[CoversClass(DbalAttemptRepository::class)]
#[CoversClass(AssessmentTables::class)]
#[CoversClass(AssessmentSchemaListener::class)]
#[CoversClass(Json::class)]
#[CoversClass(StoredAttempt::class)]
final class RepositoriesTest extends TestCase
{
    public function testTheVersionsOfTheQuestionsAndStimuli(): void
    {
        $stage = new Stage();
        $stage->administration->importDocument(Documents::json('Which city is the capital of France today?'));

        self::assertSame(2, $stage->questions->latest('capital')?->version);
        self::assertSame('Which city is the capital of France?', $stage->questions->find('capital', 1)?->stem);
        self::assertNull($stage->questions->find('capital', 3));
        self::assertNull($stage->questions->latest('missing'));
        self::assertSame([2, 1], array_map(static fn (Question $question): int => $question->version, $stage->questions->versions('capital')));
        self::assertSame([], $stage->questions->versions('missing'));
        self::assertSame(['author', 'capital', 'cloze', 'earth', 'essay', 'order', 'pairs', 'pi', 'primes'], array_map(static fn (Question $question): string => $question->id, $stage->questions->latestOfEach()));
        self::assertSame([2], array_map(static fn (Question $question): int => $question->version, $stage->questions->latestOfEach(1, 1)));
        self::assertSame(['author'], array_map(static fn (Question $question): string => $question->id, $stage->questions->latestOfEach(0, -5)));
        self::assertSame('single_choice', $stage->connection->fetchOne('SELECT question_type FROM phil_assessment_questions WHERE question_id = ? AND version = 2', ['capital']));
        self::assertSame('2026-11-24 10:00:00', $stage->connection->fetchOne('SELECT created_at FROM phil_assessment_questions WHERE question_id = ? AND version = 2', ['capital']));
        self::assertSame('The solar system', $stage->questions->latestStimulus('passage')?->title);
        self::assertSame(1, $stage->questions->findStimulus('passage', 1)?->version);
        self::assertNull($stage->questions->findStimulus('passage', 2));
        self::assertNull($stage->questions->latestStimulus('missing'));

        $stage->questions->addStimulus(new Stimulus('passage', 2, 'New', 'Text'));
        self::assertSame('New', $stage->questions->latestStimulus('passage')?->title);
    }

    public function testAVersionIsWrittenOnce(): void
    {
        $stage = new Stage();

        try {
            $stage->questions->add(new Question('capital', 1, 'Stem', new TrueFalseInteraction(true)));
            self::fail('A version is written once.');
        } catch (InvalidQuestion $invalidQuestion) {
            self::assertSame('The version 1 of the question "capital" exists.', $invalidQuestion->getMessage());
        }

        $this->expectExceptionMessageIsOrContains('The version 1 of the stimulus "passage" exists.');

        $stage->questions->addStimulus(new Stimulus('passage', 1, 'T', 'Text'));
    }

    public function testTheAssessmentsAndTheirAccommodations(): void
    {
        $stage = new Stage();

        self::assertSame(['drill', 'quiz', 'sure'], array_map(static fn (Assessment $assessment): string => $assessment->id, $stage->assessments->all()));
        self::assertSame('General knowledge', $stage->assessments->find('quiz')?->title);
        self::assertNull($stage->assessments->find('missing'));

        $stage->assessments->save(new Assessment('quiz', 'Renamed', $stage->assessments->find('quiz')->items, $stage->assessments->find('quiz')->behaviour));
        self::assertSame('Renamed', $stage->assessments->find('quiz')?->title);
        self::assertCount(3, $stage->assessments->all());

        self::assertNull($stage->assessments->accommodation('quiz', 'ada'));
        $stage->assessments->saveAccommodation('quiz', new Accommodation('ada', 60, 1));
        $stage->assessments->saveAccommodation('quiz', new Accommodation('ada', 120, 2));
        $stage->assessments->saveAccommodation('drill', new Accommodation('ada', 30));
        $stage->assessments->saveAccommodation('quiz', new Accommodation('bob', 10));

        self::assertEquals(new Accommodation('ada', 120, 2), $stage->assessments->accommodation('quiz', 'ada'));
        self::assertEquals([new Accommodation('ada', 120, 2), new Accommodation('bob', 10)], $stage->assessments->accommodations('quiz'));
        self::assertEquals(['drill' => new Accommodation('ada', 30), 'quiz' => new Accommodation('ada', 120, 2)], $stage->assessments->accommodationsOf('ada'));

        $stage->assessments->eraseAccommodationsOf('ada');
        self::assertSame([], $stage->assessments->accommodationsOf('ada'));
        self::assertCount(1, $stage->assessments->accommodations('quiz'));
    }

    public function testTheAttemptsAndTheirRevisions(): void
    {
        $stage = new Stage();
        $quiz = $stage->assessments->find('quiz');
        self::assertNotNull($quiz);
        $first = Attempt::start('00000000-0000-7000-8000-000000000001', $quiz, $stage->questions, 'ada', null, $stage->clock->now());
        self::assertTrue($stage->attempts->add($first, 1));
        $stage->clock->modify('+1 minute');

        $second = Attempt::start('00000000-0000-7000-8000-000000000002', $quiz, $stage->questions, 'ada', null, $stage->clock->now());
        self::assertFalse($stage->attempts->add($second, 1), 'ada already has a first attempt');
        self::assertNull($stage->attempts->find($second->id));
        self::assertTrue($stage->attempts->add($second, 2));
        self::assertTrue($stage->attempts->add(Attempt::start('00000000-0000-7000-8000-000000000003', $quiz, $stage->questions, 'bob', null, $stage->clock->now()), 1), 'the number is counted per person');
        $drill = $stage->assessments->find('drill');
        self::assertNotNull($drill);
        self::assertTrue($stage->attempts->add(Attempt::start('00000000-0000-7000-8000-000000000004', $drill, $stage->questions, 'bob', null, $stage->clock->now()), 1), 'and per assessment');

        $stored = $stage->attempts->find($first->id);
        self::assertNotNull($stored);
        self::assertSame(1, $stored->revision);
        self::assertEquals($first, $stored->attempt);
        self::assertNull($stage->attempts->find('missing'));
        self::assertSame([$second->id, $first->id], array_map(static fn (Attempt $attempt): string => $attempt->id, $stage->attempts->of('quiz', 'ada')));
        self::assertSame([$first->id, $second->id], array_map(static fn (Attempt $attempt): string => $attempt->id, $stage->attempts->ofPerson('ada')));
        self::assertCount(0, $stage->attempts->ended('quiz', 5));

        $ended = $first->end(EndReason::Submitted, $stage->clock->now());
        self::assertTrue($stage->attempts->update($ended, 1));
        self::assertFalse($stage->attempts->update($ended, 1));
        self::assertSame(2, $stage->attempts->find($first->id)?->revision);
        self::assertSame('submitted', $stage->connection->fetchOne('SELECT end_reason FROM phil_assessment_attempts WHERE id = ?', [$first->id]));
        self::assertSame('2026-11-24 10:01:00', $stage->connection->fetchOne('SELECT ended_at FROM phil_assessment_attempts WHERE id = ?', [$first->id]));
        self::assertSame('2026-11-24 10:10:00', $stage->connection->fetchOne('SELECT deadline FROM phil_assessment_attempts WHERE id = ?', [$first->id]));
        self::assertSame([$first->id], array_map(static fn (Attempt $attempt): string => $attempt->id, $stage->attempts->ended('quiz')));

        $stage->attempts->update($second->end(EndReason::Submitted, $stage->clock->now()->modify('+1 minute')), 1);
        self::assertSame([$second->id], array_map(static fn (Attempt $attempt): string => $attempt->id, $stage->attempts->ended('quiz', 1)));
        self::assertCount(1, $stage->attempts->ended('quiz', 0));
        self::assertCount(2, $stage->attempts->ended('quiz'));

        $stage->attempts->eraseOfPerson('ada');
        self::assertSame([], $stage->attempts->ofPerson('ada'));
        self::assertCount(2, $stage->attempts->ofPerson('bob'), 'one at the quiz, one at the drill');
    }

    public function testTheTablesOfTheBundle(): void
    {
        // The tables are the bundle's schema: a change here asks for a migration of every application.
        self::assertSame([
            'CREATE TABLE phil_assessment_questions (question_id VARCHAR(64) NOT NULL, version INTEGER NOT NULL, question_type VARCHAR(32) NOT NULL, definition CLOB NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (question_id, version))',
            'CREATE TABLE phil_assessment_stimuli (stimulus_id VARCHAR(64) NOT NULL, version INTEGER NOT NULL, definition CLOB NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (stimulus_id, version))',
            'CREATE TABLE phil_assessment_assessments (assessment_id VARCHAR(64) NOT NULL, definition CLOB NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (assessment_id))',
            'CREATE TABLE phil_assessment_accommodations (assessment_id VARCHAR(64) NOT NULL, person VARCHAR(191) NOT NULL, extra_seconds INTEGER NOT NULL, extra_tries INTEGER NOT NULL, PRIMARY KEY (assessment_id, person))',
            'CREATE INDEX phil_assessment_accommodations_person ON phil_assessment_accommodations (person)',
            'CREATE TABLE phil_assessment_attempts (id VARCHAR(36) NOT NULL, assessment_id VARCHAR(64) NOT NULL, person VARCHAR(191) NOT NULL, sequence INTEGER NOT NULL, revision INTEGER NOT NULL, state CLOB NOT NULL, started_at DATETIME NOT NULL, deadline DATETIME DEFAULT NULL, ended_at DATETIME DEFAULT NULL, end_reason VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id))',
            'CREATE INDEX phil_assessment_attempts_person ON phil_assessment_attempts (person)',
            'CREATE INDEX phil_assessment_attempts_ended ON phil_assessment_attempts (assessment_id, ended_at)',
            'CREATE UNIQUE INDEX phil_assessment_attempts_taken ON phil_assessment_attempts (assessment_id, person, sequence)',
        ], AssessmentTables::configure(Schema::editor()->create())->toSql(new SQLitePlatform()));
    }

    public function testWholeNumbersAreBoundAsWholeNumbers(): void
    {
        $stage = new Stage();
        $integer = ParameterType::INTEGER;

        self::assertSame($integer, $stage->bound->last('INSERT INTO phil_assessment_questions')['types'][2]);
        self::assertSame($integer, $stage->bound->last('INSERT INTO phil_assessment_stimuli')['types'][2]);

        $stage->assessments->saveAccommodation('quiz', new Accommodation('ada', 60, 1));
        self::assertSame([1 => $integer, 2 => $integer], \array_slice($stage->bound->last('UPDATE phil_assessment_accommodations')['types'], 0, 2, true));

        $stage->questions->latestOfEach();
        self::assertSame(['values' => [1 => 200, 2 => 0], 'types' => [1 => $integer, 2 => $integer]], $stage->bound->last('SELECT q.definition'));
        $stage->questions->latestOfEach(5000, 3);
        self::assertSame([1 => 1000, 2 => 3], $stage->bound->last('SELECT q.definition')['values']);
        $stage->questions->latestOfEach(0, -5);
        self::assertSame([1 => 1, 2 => 0], $stage->bound->last('SELECT q.definition')['values']);

        $stage->attempts->ended('quiz');
        self::assertSame(500, $stage->bound->last('SELECT state FROM phil_assessment_attempts WHERE assessment_id = ? AND ended_at')['values'][2]);
        $stage->attempts->ended('quiz', 9999);
        self::assertSame(5000, $stage->bound->last('SELECT state FROM phil_assessment_attempts WHERE assessment_id = ? AND ended_at')['values'][2]);
    }

    public function testTheTablesAreAddedOnceWithTheirCollationOnMySql(): void
    {
        $schema = AssessmentTables::configure(Schema::editor()->create(), new MySQLPlatform());

        self::assertSame(AssessmentTables::ALL, array_map(static fn (Table $table): string => $table->getObjectName()->toString(), $schema->getTables()));
        self::assertSame('utf8mb4_bin', $schema->getTable(AssessmentTables::ATTEMPTS)->getColumn('person')->getCollation());
        self::assertFalse($schema->getTable(AssessmentTables::ATTEMPTS)->getColumn('deadline')->getNotnull());
        self::assertTrue($schema->getTable(AssessmentTables::ATTEMPTS)->getColumn('started_at')->getNotnull());
        self::assertFalse($schema->getTable(AssessmentTables::ATTEMPTS)->getColumn('end_reason')->getNotnull());
        self::assertTrue($schema->getTable(AssessmentTables::ATTEMPTS)->hasIndex('phil_assessment_attempts_taken'));
        self::assertTrue($schema->getTable(AssessmentTables::ACCOMMODATIONS)->hasIndex('phil_assessment_accommodations_person'));
        self::assertNull(AssessmentTables::configure(Schema::editor()->create())->getTable(AssessmentTables::ATTEMPTS)->getColumn('person')->getCollation());
        self::assertCount(5, AssessmentTables::configure($schema)->getTables());
    }

    public function testTheListenerAddsTheTablesToTheSchemaOfItsConnectionOnly(): void
    {
        $stage = new Stage(false);
        $listener = new AssessmentSchemaListener($stage->connection);
        $manager = self::createStub(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($stage->connection);
        $event = new GenerateSchemaEventArgs($manager, Schema::editor()->create());
        $listener->postGenerateSchema($event);
        self::assertTrue($event->getSchema()->hasTable(AssessmentTables::ATTEMPTS));

        $elsewhere = self::createStub(EntityManagerInterface::class);
        $elsewhere->method('getConnection')->willReturn(new Stage(false)->connection);
        $untouched = new GenerateSchemaEventArgs($elsewhere, Schema::editor()->create());
        $listener->postGenerateSchema($untouched);
        self::assertFalse($untouched->getSchema()->hasTable(AssessmentTables::ATTEMPTS));
    }

    public function testTheStoredValuesAreChecked(): void
    {
        self::assertSame('12', Json::string(12));
        self::assertSame(12, Json::int('12'));
        self::assertSame(-3, Json::int(-3));
        self::assertSame(['a' => 1], Json::decode('{"a":1}'));
        $deep = Json::decode(str_repeat('[', 63).'1'.str_repeat(']', 63));

        for ($level = 1; $level < 63; ++$level) {
            self::assertIsArray($deep);
            $deep = $deep[0];
        }

        self::assertSame([1], $deep, 'a definition is read 64 levels deep');
        self::assertSame('{"a":"é/"}', Json::encode(['a' => 'é/']));
        self::assertSame('{"a":1.0}', Json::encode(['a' => 1.0]));

        foreach ([static fn (): mixed => Json::string(null), static fn (): mixed => Json::int('1.5'), static fn (): mixed => Json::int("12\n"), static fn (): mixed => Json::decode(str_repeat('[', 64).'1'.str_repeat(']', 64)), static fn (): mixed => Json::int(null), static fn (): mixed => Json::decode('{')] as $read) {
            try {
                $read();
                self::fail('Refused.');
            } catch (InvalidDocument $invalidDocument) {
                self::assertNotSame('', $invalidDocument->getMessage());
            }
        }
    }
}
