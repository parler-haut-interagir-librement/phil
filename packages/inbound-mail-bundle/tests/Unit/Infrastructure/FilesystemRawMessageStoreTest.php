<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use FilesystemIterator;
use Override;
use Phil\InboundMailBundle\Application\Contract\RawMessageSealerInterface;
use Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface;
use Phil\InboundMailBundle\Domain\RawMessage;
use Phil\InboundMailBundle\Infrastructure\Filesystem\FilesystemRawMessageStore;
use Phil\InboundMailBundle\Infrastructure\KeyManagement\KeyManagementSealer;
use PHPUnit\Framework\Attributes\CoversClass;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\KeyManagement\KeyLoader\InMemoryKeyLoader;
use Symfony\Component\KeyManagement\Local\SodiumKms;

#[CoversClass(FilesystemRawMessageStore::class)]
#[CoversClass(KeyManagementSealer::class)]
final class FilesystemRawMessageStoreTest extends StoreContract
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-inbound-mail-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->directory)) {
            return;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $this->assertInstanceOf(SplFileInfo::class, $file);
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->directory);
    }

    #[Override]
    protected function store(): RawMessageStoreInterface
    {
        return new FilesystemRawMessageStore($this->directory.'/', $this->sealer('k1'));
    }

    public function testTheFileIsSealedAndPrivate(): void
    {
        $this->store()->add(new RawMessage(str_repeat('a', 64), 'Subject: secret words', ['a@example.com'], new DateTimeImmutable('@1000')));
        $path = $this->directory.'/aa/'.str_repeat('a', 64);

        self::assertFileExists($path);
        self::assertStringNotContainsString('secret words', (string) file_get_contents($path));
        self::assertStringNotContainsString('a@example.com', (string) file_get_contents($path));
        self::assertSame(0o600, fileperms($path) & 0o777);
        self::assertSame(0o700, fileperms($this->directory.'/aa') & 0o777);
        self::assertSame(1000, filemtime($path));
        self::assertSame(['aa'], array_values(array_diff((array) scandir($this->directory), ['.', '..'])));
        self::assertSame([str_repeat('a', 64)], array_values(array_diff((array) scandir($this->directory.'/aa'), ['.', '..'])), 'no temporary file left');
    }

    public function testAMessageSealedUnderAnotherKeyStillOpens(): void
    {
        $kms = new SodiumKms(new InMemoryKeyLoader(['k1' => str_repeat('k', 32), 'k2' => str_repeat('l', 32)]));
        new FilesystemRawMessageStore($this->directory, new KeyManagementSealer($kms, 'k1'))->add(new RawMessage(str_repeat('a', 64), 'raw', [], new DateTimeImmutable('@1000')));

        self::assertSame('raw', new FilesystemRawMessageStore($this->directory, new KeyManagementSealer($kms, 'k2'))->get(str_repeat('a', 64))?->raw);
        self::assertNull(new FilesystemRawMessageStore($this->directory, $this->sealer('k2', str_repeat('m', 32)))->get(str_repeat('a', 64)), 'a master key the KMS no longer holds');
        self::assertNull(new FilesystemRawMessageStore($this->directory)->get(str_repeat('a', 64)), 'sealed, read in clear');
    }

    public function testAFileMovedToAnotherKeyDoesNotOpen(): void
    {
        $store = $this->store();
        $store->add(new RawMessage(str_repeat('a', 64), 'raw', [], new DateTimeImmutable('@1000')));
        mkdir($this->directory.'/bb', 0o700);
        copy($this->directory.'/aa/'.str_repeat('a', 64), $this->directory.'/bb/'.str_repeat('b', 64));

        self::assertNull($store->get(str_repeat('b', 64)));
    }

    public function testAStoreInClear(): void
    {
        $store = new FilesystemRawMessageStore($this->directory);
        $store->add(new RawMessage(str_repeat('a', 64), 'raw', ['a@example.com'], new DateTimeImmutable('@1000.5')));

        self::assertSame('{"recipients":["a@example.com"],"received_at":"1000.500000"}'."\nraw", file_get_contents($this->directory.'/aa/'.str_repeat('a', 64)));
        self::assertEquals(new DateTimeImmutable('@1000.5'), $store->get(str_repeat('a', 64))?->receivedAt);
    }

    public function testFilesThatAreNotMessages(): void
    {
        $store = new FilesystemRawMessageStore($this->directory);
        mkdir($this->directory.'/aa', 0o700, true);

        foreach ([
            'no header line',
            "[]\nraw",
            "{\"recipients\":\"a\",\"received_at\":\"1.0\"}\nraw",
            "{\"recipients\":{\"x\":\"a@example.com\"},\"received_at\":\"1.0\"}\nraw",
            "{\"recipients\":[],\"received_at\":1}\nraw",
            "{\"recipients\":[],\"received_at\":\"yesterday\"}\nraw",
            "{\"recipients\":[1],\"received_at\":\"1.0\"}\nraw",
            "{\"recipients\":[\"nobody\"],\"received_at\":\"1.0\"}\nraw",
            "{\"recipients\":[],\"received_at\":\"1.0\",\"x\":[[1]]}\nraw",
        ] as $content) {
            file_put_contents($this->directory.'/aa/'.str_repeat('a', 64), $content);
            self::assertNull($store->get(str_repeat('a', 64)), $content);
        }

        file_put_contents($this->directory.'/aa/'.str_repeat('a', 64), "{\"recipients\":[],\"received_at\":\"1.0\"}\n");
        self::assertSame('', $store->get(str_repeat('a', 64))?->raw);
    }

    public function testIncinerationSkipsWhatIsNotAShard(): void
    {
        $store = new FilesystemRawMessageStore($this->directory);
        self::assertSame(0, $store->incinerate(new DateTimeImmutable()), 'no directory yet');

        $store->add(new RawMessage(str_repeat('a', 64), 'raw', [], new DateTimeImmutable('@1000')));
        touch($this->directory.'/loose', 1000);
        mkdir($this->directory.'/aa/nested');
        touch($this->directory.'/aa/.left-behind', 1000);
        touch($this->directory.'/aa/.recent', 3000);
        touch($this->directory.'/aa/stray', 1000);

        self::assertSame(1, $store->incinerate(new DateTimeImmutable('@2000')), 'messages are counted, not the temporary files');
        self::assertFileDoesNotExist($this->directory.'/aa/.left-behind');
        self::assertFileExists($this->directory.'/aa/.recent');
        self::assertFileExists($this->directory.'/aa/stray');
        self::assertFileExists($this->directory.'/loose');
        self::assertDirectoryExists($this->directory.'/aa/nested');
    }

    public function testADirectoryThatCannotBeWritten(): void
    {
        file_put_contents($this->directory, 'a file in the way');

        try {
            new FilesystemRawMessageStore($this->directory)->add(new RawMessage(str_repeat('a', 64), 'raw', [], new DateTimeImmutable()));
            self::fail('The store says it cannot write.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame(\sprintf('The directory "%s/aa" cannot be created.', $this->directory), $runtimeException->getMessage());
        } finally {
            unlink($this->directory);
        }
    }

    public function testAShardThatCannotBeWritten(): void
    {
        mkdir($this->directory, 0o700);
        mkdir($this->directory.'/aa', 0o500);

        try {
            new FilesystemRawMessageStore($this->directory)->add(new RawMessage(str_repeat('a', 64), 'raw', [], new DateTimeImmutable()));
            self::fail('The store says it cannot write.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame(\sprintf('The directory "%s/aa" cannot be written.', $this->directory), $runtimeException->getMessage());
        } finally {
            chmod($this->directory.'/aa', 0o700);
        }
    }

    public function testADuplicateIsNeitherSealedNorWrittenAgain(): void
    {
        $sealer = $this->countingSealer();
        $store = new FilesystemRawMessageStore($this->directory, $sealer);
        $key = 'ab'.str_repeat('c', 62);

        self::assertTrue($store->add(new RawMessage($key, 'raw', [], new DateTimeImmutable('@1000'))));
        self::assertFalse($store->add(new RawMessage($key, 'raw', [], new DateTimeImmutable('@1000'))));
        self::assertSame(1, $sealer->seals);
        self::assertFileExists($this->directory.'/ab/'.$key, 'the shard is the first two characters of the key');
    }

    public function testAKeyThatIsNotAKeyIsNotRead(): void
    {
        $sealer = $this->countingSealer();
        $store = new FilesystemRawMessageStore($this->directory, $sealer);
        $key = str_repeat('a', 64);
        $store->add(new RawMessage($key, 'raw', [], new DateTimeImmutable('@1000')));
        mkdir($this->directory.'/aa/aa');

        self::assertNull($store->get('aa/../'.$key));
        self::assertSame(0, $sealer->opens, 'the path a key that is not one would point to is never opened');

        $store->markProcessed('aa/../'.$key);
        self::assertFalse($store->isProcessed($key), 'nor noted processed');
    }

    public function testTheSealerOpensOnlyItsOwnContext(): void
    {
        $sealer = $this->sealer('k1');
        $sealed = $sealer->seal('content', 'ctx');

        self::assertSame('content', $sealer->open($sealed, 'ctx'));
        self::assertNotSame($sealed, $sealer->seal('content', 'ctx'));
        self::assertNull($sealer->open($sealed, 'other'));
        self::assertNull($sealer->open('not an envelope', 'ctx'));
    }

    /**
     * @return RawMessageSealerInterface&object{seals: int, opens: int}
     */
    private function countingSealer(): RawMessageSealerInterface
    {
        return new class($this->sealer('k1')) implements RawMessageSealerInterface {
            public int $seals = 0;

            public int $opens = 0;

            public function __construct(
                private readonly RawMessageSealerInterface $sealer,
            ) {
            }

            #[Override]
            public function seal(string $content, string $context): string
            {
                ++$this->seals;

                return $this->sealer->seal($content, $context);
            }

            #[Override]
            public function open(string $sealed, string $context): ?string
            {
                ++$this->opens;

                return $this->sealer->open($sealed, $context);
            }
        };
    }

    private function sealer(string $keyId, string $key = ''): KeyManagementSealer
    {
        return new KeyManagementSealer(new SodiumKms(new InMemoryKeyLoader([$keyId => '' === $key ? str_repeat('k', 32) : $key])), $keyId);
    }
}
