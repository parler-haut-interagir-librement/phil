<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Infrastructure\Memory\InMemoryTaskRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryTaskRepository::class)]
final class InMemoryTaskRepositoryTest extends RepositoryContract
{
    private InMemoryTaskRepository $repository;

    #[Override]
    protected function setUp(): void
    {
        $this->repository = new InMemoryTaskRepository();
    }

    #[Override]
    protected function store(): TaskRepositoryInterface
    {
        return $this->repository;
    }

    public function testResettingForgetsEverything(): void
    {
        $this->board(self::B1);
        $this->task(self::T1);
        $this->repository->reset();

        self::assertNull($this->repository->board(self::B1));
        self::assertNull($this->repository->task(self::T1));
    }

    public function testACopyIsAnswered(): void
    {
        $board = $this->board(self::B1);
        $board->rename('Changed after');

        $task = $this->task(self::T1);
        $task->retitle('Changed after');

        self::assertSame('Convention', $this->repository->board(self::B1)?->name());
        self::assertSame('Convention', $this->repository->boards('crew', false)[0]->name());
        self::assertSame('Convention', $this->repository->boardsCreatedBy('ana', null, 1)[0]->name());
        self::assertSame('Task '.self::T1, $this->repository->task(self::T1)?->title());

        $kept = $this->repository->task(self::T1);
        self::assertNotNull($kept);
        $this->repository->updateTask($kept);
        $kept->retitle('Changed after the write');
        self::assertSame('Task '.self::T1, $this->repository->task(self::T1)?->title());

        $read = $this->repository->board(self::B1);
        self::assertNotNull($read);
        $this->repository->updateBoard($read);
        $read->rename('Changed after the write');
        self::assertSame('Convention', $this->repository->board(self::B1)?->name());
    }
}
