<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\FormsBundle\Application\AddressRekeying;
use Phil\FormsBundle\Application\HmacEmailDigester;
use Phil\FormsBundle\Application\SealedValues;
use Phil\FormsBundle\Domain\Contract\FieldSealer;
use Phil\FormsBundle\Domain\Exception\UnreadableValue;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\Subject\EmailDigester;
use Phil\FormsBundle\Infrastructure\Console\RekeyAddressesCommand;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineFormRepository;
use Phil\FormsBundle\Tests\Unit\Fixtures\Database;
use Phil\FormsBundle\Tests\Unit\Fixtures\Forms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * After a change of `digest_key`, the digests kept under the previous keys are recomputed from the address the entry
 * holds, so that the old key can leave the configuration at once.
 */
#[CoversClass(RekeyAddressesCommand::class)]
#[CoversClass(AddressRekeying::class)]
#[CoversClass(DoctrineFormRepository::class)]
final class RekeyAddressesCommandTest extends TestCase
{
    private EntityManagerInterface $entityManager;

    private DoctrineFormRepository $repository;

    private Form $form;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $this->repository = new DoctrineFormRepository($this->entityManager);
        $this->form = Forms::registration();
        $this->form->identifyBy('email');

        $this->repository->save($this->form);
    }

    public function testTheOldKeyCanLeaveOnceTheDigestsAreRecomputed(): void
    {
        $old = $this->entry('Ada@Example.com', 'old');
        $older = $this->entry('ada@example.com', 'older');
        $current = $this->entry('grace@example.com', 'new');
        $ofAnAccount = $this->entry('ada@example.com', 'old', 'member-7');
        $withoutAddress = $this->entry('ada@example.com', null);

        self::assertSame([Command::SUCCESS, "1 address(es) under the current key, 3 to recompute with --write, 0 left under another key.\n"], $this->rekey(new HmacEmailDigester('new', ['old', 'older'])));
        self::assertSame([], $this->found('new'), 'nothing is written without --write');

        self::assertSame([Command::SUCCESS, "1 address(es) under the current key, 3 recomputed, 0 left under another key.\n"], $this->rekey(new HmacEmailDigester('new', ['old', 'older']), write: true));
        self::assertSame([$old->id, $older->id], $this->found('new'), 'found without the old keys, an account apart');
        self::assertSame([$current->id], $this->found('new', 'grace@example.com'));
        self::assertSame(new HmacEmailDigester('new')->digest('ada@example.com'), $this->digestOf($ofAnAccount));
        self::assertNull($this->digestOf($withoutAddress));

        self::assertSame([Command::SUCCESS, "4 address(es) under the current key, 0 recomputed, 0 left under another key.\n"], $this->rekey(new HmacEmailDigester('new'), write: true));
    }

    public function testADigestThatNoKeyExplainsIsLeftAndTheCommandFails(): void
    {
        $lost = $this->entry('ada@example.com', 'lost');
        $digest = $this->digestOf($lost);

        self::assertSame([Command::FAILURE, "0 address(es) under the current key, 0 recomputed, 1 left under another key.\nKeep the previous keys until the entries left are deleted, or add the key they were kept under.\n"], $this->rekey(new HmacEmailDigester('new', ['old']), write: true));
        self::assertSame($digest, $this->digestOf($lost));
    }

    public function testADigesterWithoutPreviousKeysRecomputesNothing(): void
    {
        $this->entry('ada@example.com', 'old');
        $digester = new class implements EmailDigester {
            #[Override]
            public function digest(string $email): string
            {
                return new HmacEmailDigester('new')->digest($email);
            }
        };

        self::assertSame(Command::FAILURE, $this->rekey($digester, write: true)[0]);
    }

    public function testASealedAddressIsOpenedAndOneThatDoesNotOpenIsLeft(): void
    {
        $this->entry('ada@example.com', 'old', sealed: true);
        $digester = new HmacEmailDigester('new', ['old']);

        self::assertSame(Command::FAILURE, $this->rekey($digester, write: true)[0], 'no sealer opens it');
        self::assertSame([Command::SUCCESS, "0 address(es) under the current key, 1 recomputed, 0 left under another key.\n"], $this->rekey($digester, write: true, sealer: $this->sealer()));
        self::assertCount(1, $this->found('new'));
    }

    public function testAnAddressInClearNeedsNoOtherValueToOpen(): void
    {
        $form = $this->repository->byKey('inscription');
        self::assertNotNull($form);
        $at = new DateTimeImmutable('2026-11-01 10:00 UTC');
        $this->repository->save(Entry::of($form, ['name' => 'sealed'] + Forms::values(), $at, $at->modify('+30 days'), 'fr', null, new HmacEmailDigester('old')->digest('ada@example.com'), sealed: ['name']));

        self::assertSame(Command::SUCCESS, $this->rekey(new HmacEmailDigester('new', ['old']), write: true)[0]);
        self::assertCount(1, $this->found('new'));
    }

    public function testTheEntriesReadDoNotPileUpInMemory(): void
    {
        $this->entry('ada@example.com', 'old');
        $this->entry('ada@example.com', 'old');
        $this->entityManager->clear();

        self::assertCount(2, iterator_to_array($this->repository->entriesWithDigest(), false));
        self::assertSame([], $this->entityManager->getUnitOfWork()->getIdentityMap()[Entry::class] ?? []);
    }

    public function testMoreEntriesThanABatchAreAllRead(): void
    {
        for ($i = 0; $i < 201; ++$i) {
            $this->entry('ada@example.com', 'old');
        }

        self::assertSame("0 address(es) under the current key, 201 recomputed, 0 left under another key.\n", $this->rekey(new HmacEmailDigester('new', ['old']), write: true)[1]);
        self::assertCount(201, $this->found('new'));
    }

    /**
     * @return array{int, string} the exit code and what the command says
     */
    private function rekey(EmailDigester $digester, bool $write = false, ?FieldSealer $sealer = null): array
    {
        $this->entityManager->clear();
        $tester = new CommandTester(new RekeyAddressesCommand(new AddressRekeying($this->repository, $digester, new SealedValues($sealer))));
        $code = $tester->execute($write ? ['--write' => true] : []);
        $this->entityManager->clear();

        return [$code, $tester->getDisplay(true)];
    }

    /**
     * @return list<string> the entries a visitor's request finds with this key only
     */
    private function found(string $key, string $address = 'ada@example.com'): array
    {
        return array_map(static fn (Entry $entry): string => $entry->id, $this->repository->about('nobody', new HmacEmailDigester($key)->digest($address)));
    }

    private function digestOf(Entry $entry): ?string
    {
        $digest = $this->entityManager->getConnection()->fetchOne('SELECT email_digest FROM phil_form_entry WHERE id = ?', [$entry->id]);

        return \is_string($digest) ? $digest : null;
    }

    private function entry(string $address, ?string $key, ?string $subject = null, bool $sealed = false): Entry
    {
        static $second = 0;
        $form = $this->repository->byKey('inscription');
        self::assertNotNull($form);
        $at = new DateTimeImmutable('2026-11-01 10:00 UTC')->modify(\sprintf('+%d seconds', ++$second));
        $values = ['consent' => true, 'email' => $sealed ? strrev($address) : $address] + Forms::values();
        $entry = Entry::of($form, $values, $at, $at->modify('+30 days'), 'fr', $subject, null === $key ? null : new HmacEmailDigester($key)->digest($address), sealed: $sealed ? ['email'] : []);
        $this->repository->save($entry);

        return $entry;
    }

    private function sealer(): FieldSealer
    {
        return new class implements FieldSealer {
            #[Override]
            public function seal(string $value, string $context): string
            {
                return strrev($value);
            }

            #[Override]
            public function open(string $sealed, string $context): string
            {
                return '' === $sealed ? throw UnreadableValue::of($context) : strrev($sealed);
            }
        };
    }
}
