<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Infrastructure;

use Doctrine\ORM\EntityManager;
use Override;
use Phil\FormsBundle\Infrastructure\Console\RereadWebhooksCommand;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineFormRepository;
use Phil\FormsBundle\Tests\Unit\Fixtures\Database;
use Phil\FormsBundle\Tests\Unit\Fixtures\Forms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(RereadWebhooksCommand::class)]
final class RereadWebhooksCommandTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineFormRepository $repository;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $this->repository = new DoctrineFormRepository($this->entityManager);
    }

    public function testADryRunNamesWhatItWouldChangeAndSavesNothing(): void
    {
        $this->storeWebhooks();
        $command = new RereadWebhooksCommand($this->repository);
        self::assertSame('phil:forms:reread-webhooks', $command->getName());

        $tester = new CommandTester($command);
        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertSame(
            "b-ip: refused, \"https://10.0.0.5/…\" is not an https URL on a host name.\n"
            ."c-old: to rewrite in its canonical form.\n"
            ."d-plain: refused, \"http://hooks.example.com/…\" is not an https URL on a host name.\n"
            ."4 webhook(s) read, 1 to rewrite with --write, 2 refused.\n",
            $tester->getDisplay(),
        );

        $this->entityManager->flush();
        self::assertSame(
            ['a-kept' => 'https://hooks.example.com/forms', 'aa-none' => null, 'b-ip' => 'https://10.0.0.5/s3cr3t', 'c-old' => 'HTTPS://Hooks.Example.COM:443/a/../forms', 'd-plain' => 'http://hooks.example.com/k3y'],
            $this->stored(),
        );
    }

    public function testWritingKeepsTheCanonicalFormsAndLeavesTheRefusedInPlace(): void
    {
        $this->storeWebhooks();

        $tester = new CommandTester(new RereadWebhooksCommand($this->repository));
        self::assertSame(Command::FAILURE, $tester->execute(['--write' => true]));
        self::assertStringContainsString("c-old: rewritten in its canonical form.\n", $tester->getDisplay());
        self::assertStringEndsWith("4 webhook(s) read, 1 rewritten, 2 refused.\n", $tester->getDisplay());
        self::assertSame(
            ['a-kept' => 'https://hooks.example.com/forms', 'aa-none' => null, 'b-ip' => 'https://10.0.0.5/s3cr3t', 'c-old' => 'https://hooks.example.com/forms', 'd-plain' => 'http://hooks.example.com/k3y'],
            $this->stored(),
        );
    }

    public function testWebhooksTheRulesAcceptLeaveTheCommandSucceeding(): void
    {
        $form = Forms::registration('a-kept');
        $form->notify([], 'https://hooks.example.com/forms');

        $this->repository->save($form, Forms::registration('b-none'));

        $tester = new CommandTester(new RereadWebhooksCommand($this->repository));
        self::assertSame(Command::SUCCESS, $tester->execute(['--write' => true]));
        self::assertSame("1 webhook(s) read, 0 rewritten, 0 refused.\n", $tester->getDisplay());
    }

    /**
     * Webhooks stored before `Form::notify()` read them with `phil/url`, written past it in the table.
     */
    private function storeWebhooks(): void
    {
        $kept = Forms::registration('a-kept');
        $kept->notify([], 'https://hooks.example.com/forms');

        $this->repository->save($kept, Forms::registration('b-ip'), Forms::registration('c-old'), Forms::registration('d-plain'), Forms::registration('aa-none'));

        $connection = $this->entityManager->getConnection();

        foreach (['b-ip' => 'https://10.0.0.5/s3cr3t', 'c-old' => 'HTTPS://Hooks.Example.COM:443/a/../forms', 'd-plain' => 'http://hooks.example.com/k3y'] as $key => $url) {
            $connection->update('phil_form', ['webhook_url' => $url], ['form_key' => $key]);
        }

        $this->entityManager->clear();
    }

    /**
     * @return array<string, string|null>
     */
    private function stored(): array
    {
        /** @var array<string, string|null> */
        return $this->entityManager->getConnection()->fetchAllKeyValue('SELECT form_key, webhook_url FROM phil_form ORDER BY form_key');
    }
}
