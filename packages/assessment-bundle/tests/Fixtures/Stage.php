<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Fixtures;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Phil\AssessmentBundle\Application\Attempts;
use Phil\AssessmentBundle\Application\BankAdministration;
use Phil\AssessmentBundle\Application\Marking;
use Phil\AssessmentBundle\Application\View\AttemptPresenter;
use Phil\AssessmentBundle\Infrastructure\Doctrine\AssessmentTables;
use Phil\AssessmentBundle\Infrastructure\Doctrine\DbalAssessmentRepository;
use Phil\AssessmentBundle\Infrastructure\Doctrine\DbalAttemptRepository;
use Phil\AssessmentBundle\Infrastructure\Doctrine\DbalQuestionBankRepository;
use Symfony\Component\Clock\MockClock;

/**
 * The bundle's services on a SQLite database in memory, its tables created, the document of the tests imported, and a
 * clock the tests move.
 */
final class Stage
{
    public readonly Connection $connection;

    public readonly MockClock $clock;

    public readonly DbalQuestionBankRepository $questions;

    public readonly DbalAssessmentRepository $assessments;

    public readonly DbalAttemptRepository $attempts;

    public readonly BankAdministration $administration;

    public readonly Attempts $service;

    public readonly Marking $marking;

    public readonly AttemptPresenter $presenter;

    public readonly BoundParameters $bound;

    public function __construct(bool $import = true)
    {
        $this->bound = new BoundParameters();
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], new Configuration()->setMiddlewares([$this->bound]));

        foreach (AssessmentTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->clock = new MockClock('2026-11-24 10:00:00 UTC');
        $this->questions = new DbalQuestionBankRepository($this->connection, $this->clock);
        $this->assessments = new DbalAssessmentRepository($this->connection, $this->clock);
        $this->attempts = new DbalAttemptRepository($this->connection);
        $this->administration = new BankAdministration($this->questions, $this->assessments);
        $this->service = new Attempts($this->attempts, $this->assessments, $this->questions, $this->clock, 5);
        $this->marking = new Marking($this->attempts, $this->questions, $this->clock);
        $this->presenter = new AttemptPresenter($this->questions, $this->clock);

        if ($import) {
            $this->administration->importDocument(Documents::json());
        }
    }
}
