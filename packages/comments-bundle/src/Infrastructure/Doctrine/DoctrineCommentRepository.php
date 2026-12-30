<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Infrastructure\Doctrine;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Override;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\CommentsBundle\Domain\Repository\CommentRepository;
use Phil\CommentsBundle\Domain\ValueObject\FormerText;
use Phil\DoctrineBehaviours\Versions;
use Phil\DoctrineBehaviours\VersionStore;
use Phil\Resource\ResourceReference;

/**
 * The comments in the table `phil_comment`, through the entity manager; each save and removal is flushed.
 */
final readonly class DoctrineCommentRepository implements CommentRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Versions $versions,
        private VersionStore $store,
    ) {
    }

    #[Override]
    public function get(string $id): ?Comment
    {
        return $this->entityManager->find(Comment::class, $id);
    }

    #[Override]
    public function ofThreads(array $threads): array
    {
        return [] === $threads ? [] : $this->entityManager->getRepository(Comment::class)->findBy(['thread' => $threads], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    #[Override]
    public function save(Comment $comment): void
    {
        $this->entityManager->persist($comment);
        $this->entityManager->flush();
    }

    #[Override]
    public function remove(Comment $comment): void
    {
        $this->entityManager->wrapInTransaction(function () use ($comment): void {
            $this->store->delete(Comment::class, [$comment->id]);
            $this->entityManager->remove($comment);
        });
    }

    #[Override]
    public function edit(Comment $comment, Closure $change): bool
    {
        try {
            $this->versions->revise($comment, $change);
        } catch (EntityNotFoundException) {
            return false;
        }

        return true;
    }

    #[Override]
    public function formerTexts(Comment $comment, int $limit): array
    {
        return array_map(FormerText::of(...), $this->versions->list($comment, max(1, $limit)));
    }

    #[Override]
    public function by(ResourceReference $member): array
    {
        $comments = $this->ofMember($member);
        $versions = $this->store->of(Comment::class, array_map(static fn (Comment $comment): string => $comment->id, $comments));

        return array_map(static fn (Comment $comment): array => [$comment, array_map(FormerText::of(...), $versions[$comment->id] ?? [])], $comments);
    }

    #[Override]
    public function reassign(ResourceReference $member, ResourceReference $standIn): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($member, $standIn): int {
            $this->entityManager->flush();
            $this->store->delete(Comment::class, array_map(static fn (Comment $comment): string => $comment->id, $this->ofMember($member)));
            $this->store->reattribute(Comment::class, $member->toString(), $standIn->toString());
            $this->rename('editedBy', $member, $standIn);
            $changed = $this->rename('author', $member, $standIn);
            $this->entityManager->clear();

            return $changed;
        });
    }

    /**
     * @return list<Comment>
     */
    private function ofMember(ResourceReference $member): array
    {
        // `utf8mb4_bin` ignores final spaces, which PHP does not.
        /** @var list<Comment> */
        return $this->entityManager->createQueryBuilder()
            ->select('x')
            ->from(Comment::class, 'x')
            ->where('x.author = :author AND LENGTH(x.author) = LENGTH(:author)')
            ->setParameter('author', $member->toString())
            ->orderBy('x.createdAt')
            ->addOrderBy('x.id')
            ->getQuery()
            ->getResult();
    }

    private function rename(string $field, ResourceReference $member, ResourceReference $standIn): int
    {
        $changed = $this->entityManager->createQueryBuilder()
            ->update(Comment::class, 'x')
            ->set('x.'.$field, ':to')
            ->where(\sprintf('x.%1$s = :from AND LENGTH(x.%1$s) = LENGTH(:from)', $field))
            ->setParameter('to', $standIn->toString())
            ->setParameter('from', $member->toString())
            ->getQuery()
            ->execute();

        return \is_int($changed) ? $changed : 0;
    }
}
