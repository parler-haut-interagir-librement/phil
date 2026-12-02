<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface;
use Phil\QaBundle\Infrastructure\Memory\InMemoryQuestionRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryQuestionRepository::class)]
final class InMemoryQuestionRepositoryTest extends RepositoryContract
{
    private InMemoryQuestionRepository $store;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryQuestionRepository();
    }

    #[Override]
    protected function store(): QuestionRepositoryInterface
    {
        return $this->store;
    }

    /**
     * The memory store keeps the objects themselves: there is nothing to forget.
     */
    #[Override]
    protected function refresh(): void
    {
    }
}
