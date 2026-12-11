<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Fixtures;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use Doctrine\DBAL\ParameterType;
use Override;

/**
 * Records the values and the types each statement binds: SQLite takes a whole number bound as a string, MySQL and
 * PostgreSQL do not in every place — a LIMIT among them.
 */
final class BoundParameters implements Middleware
{
    /**
     * @var list<array{sql: string, values: array<int|string, mixed>, types: array<int|string, ParameterType>}>
     */
    public array $statements = [];

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        return new class($driver, $this) extends AbstractDriverMiddleware {
            public function __construct(Driver $driver, private readonly BoundParameters $recorder)
            {
                parent::__construct($driver);
            }

            #[Override]
            public function connect(array $params): DriverConnection
            {
                return new class(parent::connect($params), $this->recorder) extends AbstractConnectionMiddleware {
                    public function __construct(DriverConnection $connection, private readonly BoundParameters $recorder)
                    {
                        parent::__construct($connection);
                    }

                    #[Override]
                    public function prepare(string $sql): Statement
                    {
                        return new class(parent::prepare($sql), $this->recorder, $sql) extends AbstractStatementMiddleware {
                            /** @var array<int|string, mixed> */
                            private array $values = [];

                            /** @var array<int|string, ParameterType> */
                            private array $types = [];

                            public function __construct(Statement $statement, private readonly BoundParameters $recorder, private readonly string $sql)
                            {
                                parent::__construct($statement);
                            }

                            #[Override]
                            public function bindValue(int|string $param, mixed $value, ParameterType $type): void
                            {
                                $this->values[$param] = $value;
                                $this->types[$param] = $type;
                                parent::bindValue($param, $value, $type);
                            }

                            #[Override]
                            public function execute(): Result
                            {
                                $this->recorder->statements[] = ['sql' => $this->sql, 'values' => $this->values, 'types' => $this->types];

                                return parent::execute();
                            }
                        };
                    }
                };
            }
        };
    }

    /**
     * The values and the types of the last statement whose SQL starts so.
     *
     * @phpstan-impure
     * @return array{values: array<int|string, mixed>, types: array<int|string, ParameterType>}
     */
    public function last(string $start): array
    {
        foreach (array_reverse($this->statements) as $statement) {
            if (str_starts_with($statement['sql'], $start)) {
                return ['values' => $statement['values'], 'types' => $statement['types']];
            }
        }

        throw new \LogicException(\sprintf('No statement starts with "%s".', $start));
    }
}
