<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManager;
use Override;
use Phil\FormsBundle\Application\HmacEmailDigester;
use Phil\FormsBundle\Application\Retention;
use Phil\FormsBundle\Domain\Exception\InvalidAttachment;
use Phil\FormsBundle\Domain\Model\Attachment;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Infrastructure\Console\PurgeEntriesCommand;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineAttachments;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineFormRepository;
use Phil\FormsBundle\Infrastructure\Privacy\FormEntriesPrivacy;
use Phil\FormsBundle\Tests\Unit\Fixtures\Database;
use Phil\FormsBundle\Tests\Unit\Fixtures\Forms;
use Phil\FormsBundle\Tests\Unit\Fixtures\RecordingLogger;
use Phil\FormsBundle\Tests\Unit\Fixtures\RecordingStore;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The files attached to an entry leave with it, whatever removes it, and only once the database has let it go.
 */
#[CoversClass(DoctrineAttachments::class)]
#[CoversClass(DoctrineFormRepository::class)]
#[CoversClass(Attachment::class)]
#[CoversClass(InvalidAttachment::class)]
#[CoversClass(PurgeEntriesCommand::class)]
#[CoversClass(FormEntriesPrivacy::class)]
final class DoctrineAttachmentsTest extends TestCase
{
    private EntityManager $entityManager;

    private RecordingStore $store;

    private RecordingLogger $logger;

    private DoctrineAttachments $attachments;

    private DoctrineFormRepository $repository;

    private Form $form;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $this->store = new RecordingStore();
        $this->logger = new RecordingLogger();
        $this->attachments = new DoctrineAttachments($this->entityManager, $this->store, $this->logger);
        $this->repository = new DoctrineFormRepository($this->entityManager, $this->attachments);
        $this->form = Forms::registration();
        $this->repository->save($this->form);
    }

    public function testTheFilesOfAnEntryLeaveWithItAndNoOther(): void
    {
        $entry = $this->entry('cv.pdf', 'photo.png');
        $other = $this->entry('other.pdf');
        self::assertSame(['cv.pdf', 'photo.png'], $this->attachments->of($entry));

        $this->repository->remove($entry);

        self::assertSame(['cv.pdf', 'photo.png'], $this->store->deleted);
        self::assertSame(['other.pdf'], $this->attachments->of($other));
        self::assertSame(1, $this->rows());
    }

    public function testTheFilesOfEveryEntryLeaveWithTheForm(): void
    {
        $this->entry('a.pdf');
        $this->entry('b.pdf');
        $other = Forms::registration('autre');
        $this->repository->save($other);
        $this->entryOf($other, 'c.pdf');

        $this->repository->remove($this->form);

        self::assertSame(['a.pdf', 'b.pdf'], $this->store->deleted);
        self::assertSame(1, $this->rows());
    }

    public function testATransactionRolledBackKeepsTheEntryAndItsFiles(): void
    {
        $entry = $this->entry('cv.pdf');
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        $this->repository->remove($entry);
        self::assertSame([], $this->store->deleted, 'nothing leaves before the end of the transaction');
        $connection->rollBack();
        $this->entityManager->clear();

        self::assertSame(0, $this->attachments->clean());
        self::assertSame([], $this->store->deleted);
        $kept = $this->repository->entries($this->form)[0] ?? null;
        self::assertInstanceOf(Entry::class, $kept);
        self::assertSame(['cv.pdf'], $this->attachments->of($kept));
    }

    public function testAfterATransactionOfTheApplicationThePurgeDeletesTheFiles(): void
    {
        $entry = $this->entry('cv.pdf');
        $this->entityManager->getConnection()->transactional(fn () => $this->repository->remove($entry));
        self::assertSame([], $this->store->deleted);

        $tester = new CommandTester($this->purge());
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame("0 entry(ies) deleted.\n", $tester->getDisplay());
        self::assertSame(['cv.pdf'], $this->store->deleted);
    }

    public function testAFileThatCannotBeDeletedIsTriedAgain(): void
    {
        $this->store->failing = ['jean-dupont.pdf'];
        $this->repository->remove($this->entry('jean-dupont.pdf', 'photo.png'));

        self::assertSame(['photo.png'], $this->store->deleted, 'the others are deleted');
        self::assertCount(1, $this->logger->logged);
        self::assertStringStartsWith('error The attached file {attachment} could not be deleted: {error} {"attachment":"', $this->logger->logged[0]);
        self::assertStringEndsWith('","error":"RuntimeException"}', $this->logger->logged[0]);
        self::assertStringNotContainsString('jean-dupont', $this->logger->logged[0]);

        $failed = new CommandTester($this->purge());
        self::assertSame(Command::FAILURE, $failed->execute([]));
        self::assertSame("0 entry(ies) deleted.\n1 attached file(s) could not be deleted; the next run tries again.\n", $failed->getDisplay());

        $this->store->failing = [];
        self::assertSame(0, $this->attachments->clean());
        self::assertSame(['photo.png', 'jean-dupont.pdf'], $this->store->deleted);
        self::assertSame(0, $this->rows());
    }

    public function testAFailureWithoutALoggerIsStillCounted(): void
    {
        $this->store->failing = ['cv.pdf'];
        $attachments = new DoctrineAttachments($this->entityManager, $this->store);
        new DoctrineFormRepository($this->entityManager, $attachments)->remove($this->entry('cv.pdf'));

        self::assertSame(1, $attachments->clean());
    }

    public function testEveryFileIsReadPastTheBatchAndTheFailures(): void
    {
        $references = array_map(static fn (int $number): string => 'file-'.$number, range(1, DoctrineAttachments::BATCH + 1));
        $this->store->failing = \array_slice($references, 0, DoctrineAttachments::BATCH);
        $this->repository->remove($this->entry(...$references));

        self::assertSame(['file-101'], $this->store->deleted);
        self::assertSame(DoctrineAttachments::BATCH, $this->attachments->clean());
    }

    public function testWithoutAStoreNothingIsAttachedAndNoFileIsForgotten(): void
    {
        $entry = $this->entry('cv.pdf');
        $without = new DoctrineAttachments($this->entityManager, logger: $this->logger);
        new DoctrineFormRepository($this->entityManager, $without)->remove($entry);

        self::assertSame(1, $without->clean(), 'the store was removed from the application: the file is left, and said so');
        self::assertSame([], $this->logger->logged);
        $this->expectException(InvalidAttachment::class);
        $this->expectExceptionMessageIsOrContains('No AttachmentStore is configured to delete the file with its entry');
        $without->attach($this->entry(), 'x');
    }

    public function testAReferenceIsBoundedAndForOneEntry(): void
    {
        $entry = $this->entry(str_repeat('é', 255));

        foreach (['' => '1 to 255 characters', str_repeat('é', 256) => '1 to 255 characters', str_repeat('é', 255) => 'already attached'] as $reference => $message) {
            try {
                $this->attachments->attach($entry, $reference);
                self::fail($message);
            } catch (InvalidAttachment $invalidAttachment) {
                self::assertStringContainsString($message, $invalidAttachment->getMessage());
            }
        }
    }

    public function testAnErasureDeletesTheFilesAndAnExportNamesThem(): void
    {
        $this->entry('cv.pdf');
        $this->entry();
        $privacy = new FormEntriesPrivacy($this->repository, new HmacEmailDigester('key'), attachments: $this->attachments);
        $subject = DataSubject::fromString('member-7');

        $entries = $privacy->export($subject)['entries'] ?? null;
        self::assertIsArray($entries);
        self::assertSame([['cv.pdf'], null], array_map(static fn (mixed $entry): mixed => \is_array($entry) ? $entry['attachments'] ?? null : null, $entries));

        $privacy->erase($subject);
        self::assertSame(['cv.pdf'], $this->store->deleted);
    }

    private function purge(): PurgeEntriesCommand
    {
        return new PurgeEntriesCommand(new Retention($this->repository, new MockClock(new DateTimeImmutable('2026-12-01 UTC'))), $this->attachments);
    }

    private function entry(string ...$references): Entry
    {
        return $this->entryOf($this->form, ...$references);
    }

    private function entryOf(Form $form, string ...$references): Entry
    {
        $entry = $form->submit(Forms::values(), new DateTimeImmutable('2026-12-01 10:00 UTC'), subject: 'member-7');
        $this->repository->save($entry);

        foreach ($references as $reference) {
            $this->attachments->attach($entry, $reference);
        }

        return $entry;
    }

    private function rows(): int
    {
        return $this->entityManager->getRepository(Attachment::class)->count();
    }
}
