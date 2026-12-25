<?php

declare(strict_types=1);

namespace Phil\Backup\Tests\Unit\Media;

use Closure;
use FilesystemIterator;
use Phil\Backup\Exception\BackupFailed;
use Phil\Backup\Exception\InvalidBackupValue;
use Phil\Backup\Media\MediaArchive;
use Phil\Backup\Media\MediaInventory;
use Phil\Backup\Media\MediaManifest;
use Phil\Backup\Media\MediaTree;
use Phil\Backup\Media\TarEntry;
use Phil\Backup\Media\TarReader;
use Phil\Backup\Media\TarWriter;
use Phil\Backup\Tests\Unit\Fixture\ChangingArchive;
use Phil\Backup\Tests\Unit\Fixture\Chmods;
use Phil\Backup\Tests\Unit\Fixture\Files;
use Phil\Backup\Tests\Unit\Fixture\Vanishing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionParameter;
use SplFileInfo;

require_once __DIR__.'/../Fixture/stat.php';
require_once __DIR__.'/../Fixture/chmod.php';
require_once __DIR__.'/../Fixture/scandir.php';

/**
 * Named media directories archived and written back, elsewhere, without leaving them.
 *
 * The tests of files removed while they are archived run in a process of their own: PHP keeps the first function it
 * finds for `stat()` in the namespace of `MediaArchive`, and a process that archived media before this file was
 * loaded keeps the global one and never reaches `Vanishing`.
 */
#[CoversClass(MediaArchive::class)]
#[CoversClass(MediaInventory::class)]
#[CoversClass(MediaManifest::class)]
#[CoversClass(MediaTree::class)]
final class MediaArchiveTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = Files::directory();
    }

    protected function tearDown(): void
    {
        Vanishing::reset();
        Chmods::reset();
        Files::remove($this->directory);
    }

    public function testDirectoriesAreArchivedAndWrittenBackElsewhere(): void
    {
        $uploads = $this->directory.'/u';
        mkdir($uploads.'/2026/11', 0o755, true);
        file_put_contents($uploads.'/2026/11/poster.jpg', 'jpeg');
        file_put_contents($uploads.'/b.txt', 'b');
        chmod($uploads.'/b.txt', 0o640);
        touch($uploads.'/b.txt', 1_700_000_000);
        file_put_contents($this->directory.'/outside.txt', 'outside');
        symlink($this->directory.'/outside.txt', $uploads.'/link.txt');
        symlink($this->directory, $uploads.'/linked-dir');

        $archive = new MediaArchive(['uploads' => $uploads.'/', 'documents' => $this->directory.'/not-yet']);
        self::assertFalse($archive->isEmpty());
        self::assertTrue(new MediaArchive([])->isEmpty());
        self::assertEquals(new MediaInventory(2), $archive->write($this->directory.'/media.tar'));
        self::assertEquals(new MediaInventory(2), $archive->verify($this->directory.'/media.tar'));

        $names = [];
        new TarReader($this->directory.'/media.tar')->read(static function (TarEntry $entry) use (&$names): void {
            $names[$entry->name] = [$entry->mode, $entry->modified];
        });
        self::assertSame(['uploads/', 'uploads/2026/', 'uploads/2026/11/', 'uploads/2026/11/poster.jpg', 'uploads/b.txt', 'documents/', MediaManifest::NAME], array_keys($names), 'Sorted, links and other files left out, the manifest last.');
        self::assertSame([0o755, 0], $names['documents/'], 'A media directory not created yet has the usual mode.');

        $elsewhere = new MediaArchive(['uploads' => $this->directory.'/restored/uploads', 'documents' => $this->directory.'/restored/documents']);
        mkdir($this->directory.'/restored/uploads', 0o755, true);
        file_put_contents($this->directory.'/restored/uploads/kept.txt', 'kept');
        file_put_contents($this->directory.'/restored/uploads/b.txt', 'old');
        self::assertSame(2, $elsewhere->extract($this->directory.'/media.tar'));

        self::assertSame('jpeg', file_get_contents($this->directory.'/restored/uploads/2026/11/poster.jpg'));
        self::assertSame('b', file_get_contents($this->directory.'/restored/uploads/b.txt'));
        self::assertSame(0o640, fileperms($this->directory.'/restored/uploads/b.txt') & 0o777);
        self::assertSame(1_700_000_000, filemtime($this->directory.'/restored/uploads/b.txt'));
        self::assertSame('kept', file_get_contents($this->directory.'/restored/uploads/kept.txt'), 'A file the archive does not hold is left.');
        self::assertDirectoryExists($this->directory.'/restored/documents');
    }

    public function testASocketIsLeftOut(): void
    {
        $uploads = $this->directory.'/u';
        mkdir($uploads);
        file_put_contents($uploads.'/a.txt', 'a');
        $socket = Files::listen('unix://'.$uploads.'/s');

        try {
            new MediaArchive(['uploads' => $uploads])->write($this->directory.'/media.tar');
        } finally {
            fclose($socket);
        }

        $names = [];
        new TarReader($this->directory.'/media.tar')->read(static function (TarEntry $entry) use (&$names): void {
            $names[] = $entry->name;
        });
        self::assertSame(['uploads/', 'uploads/a.txt', MediaManifest::NAME], $names, 'A socket is neither a directory nor a regular file.');
    }

    public function testPruningRemovesWhatTheArchiveDoesNotHold(): void
    {
        $source = $this->directory.'/source';
        mkdir($source.'/kept/empty', 0o755, true);
        file_put_contents($source.'/kept/a.txt', 'a');
        file_put_contents($source.'/b.txt', 'b');
        new MediaArchive(['uploads' => $source])->write($this->directory.'/media.tar');

        $target = $this->directory.'/target';
        $other = $this->directory.'/other';
        mkdir($target.'/kept', 0o755, true);
        mkdir($target.'/gone/deeper', 0o755, true);
        mkdir($other);
        file_put_contents($target.'/kept/a.txt', 'old');
        file_put_contents($target.'/kept/added.txt', 'added');
        file_put_contents($target.'/gone/deeper/c.txt', 'c');
        file_put_contents($target.'/gone-too.txt', 'gone');
        file_put_contents($other.'/untouched.txt', 'untouched');
        file_put_contents($this->directory.'/outside.txt', 'outside');
        symlink($this->directory.'/outside.txt', $target.'/link.txt');
        symlink($other, $target.'/linked-dir');
        $archive = new MediaArchive(['uploads' => $target, 'documents' => $other]);

        self::assertSame(2, $archive->extract($this->directory.'/media.tar'));
        self::assertSame(5, $archive->prune($this->directory.'/media.tar'));

        $left = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
            self::assertInstanceOf(SplFileInfo::class, $entry);
            $left[] = substr($entry->getPathname(), \strlen($target) + 1);
        }

        sort($left);
        self::assertSame(['b.txt', 'kept', 'kept/a.txt', 'kept/empty'], $left, 'Files, links and emptied directories go; an empty directory the archive holds stays.');
        self::assertSame('a', file_get_contents($target.'/kept/a.txt'));
        self::assertSame('outside', file_get_contents($this->directory.'/outside.txt'), 'A link is removed, not followed.');
        self::assertSame('untouched', file_get_contents($other.'/untouched.txt'), 'A directory the archive does not name is left.');
        self::assertSame(0, $archive->prune($this->directory.'/media.tar'));

        file_put_contents($this->directory.'/foreign.tar', '');
        $writer = TarWriter::create($this->directory.'/foreign.tar');
        $writer->addDirectory('unknown', 0o755, 0);
        $writer->close();

        $this->expectException(BackupFailed::class);
        $this->expectExceptionMessageIsOrContains('The archive holds media of "unknown", which the configuration does not name.');
        $archive->prune($this->directory.'/foreign.tar');
    }

    public function testALinkInTheWayIsReplacedAndALinkedDirectoryIsNotLeft(): void
    {
        $source = $this->directory.'/source';
        mkdir($source.'/sub', 0o755, true);
        file_put_contents($source.'/a.txt', 'a');
        file_put_contents($source.'/sub/b.txt', 'b');
        new MediaArchive(['media' => $source])->write($this->directory.'/media.tar');

        $target = $this->directory.'/target';
        mkdir($target);
        file_put_contents($this->directory.'/secret', 'secret');
        symlink($this->directory.'/secret', $target.'/a.txt');
        mkdir($this->directory.'/elsewhere');
        symlink($this->directory.'/elsewhere', $target.'/sub');

        try {
            new MediaArchive(['media' => $target])->extract($this->directory.'/media.tar');
            self::fail('A linked directory leads out.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame('The media path media/sub/ leads out of its directory through a link.', $backupFailed->getMessage());
        }

        self::assertSame('secret', file_get_contents($this->directory.'/secret'));
        self::assertSame('a', file_get_contents($target.'/a.txt'));
        self::assertFalse(is_link($target.'/a.txt'), 'A link in the way of a file is replaced, never written through.');
        self::assertFileDoesNotExist($this->directory.'/elsewhere/b.txt');
    }

    public function testAnArchiveIsVerifiedWholeBeforeAnythingIsWritten(): void
    {
        file_put_contents($this->directory.'/a', 'a');

        foreach ([
            'other/a' => 'The archive holds media of "other", which the configuration does not name.',
            '/etc/passwd' => 'The archive holds media of "", which the configuration does not name.',
            'media/../a' => 'The media path media/../a is not a plain relative path.',
            'media/./a' => 'The media path media/./a is not a plain relative path.',
            'media//a' => 'The media path media//a is not a plain relative path.',
            'media/..\\..\\a' => 'The media path media/..\\..\\a is not a plain relative path.',
            'media/sub\\a' => 'The media path media/sub\\a is not a plain relative path.',
            'media/C:' => 'The media path media/C: is not a plain relative path.',
            'media/c:/a' => 'The media path media/c:/a is not a plain relative path.',
            'media/Z:x' => 'The media path media/Z:x is not a plain relative path.',
        ] as $path => $message) {
            $writer = TarWriter::create($this->directory.'/media.tar');
            $writer->addFile('media/first', $this->directory.'/a', 0o644, 0);
            $writer->addFile($path, $this->directory.'/a', 0o644, 0);
            $writer->close();

            try {
                new MediaArchive(['media' => $this->directory.'/target'])->extract($this->directory.'/media.tar');
                self::fail($path);
            } catch (BackupFailed $backupFailed) {
                self::assertSame($message, $backupFailed->getMessage());
                self::assertFileDoesNotExist($this->directory.'/target/first', 'Nothing is written before the whole archive is read.');
            }
        }
    }

    public function testAPathHeldTwiceIsRefused(): void
    {
        file_put_contents($this->directory.'/a', 'a');
        $archive = new MediaArchive(['media' => $this->directory.'/target', 'same' => $this->directory.'/target', 'other' => $this->directory.'/elsewhere']);

        foreach ([
            'a file twice' => [['media/first', 'file'], ['media/first', 'file'], 'media/first'],
            'a directory twice' => [['media/sub', 'directory'], ['media/sub', 'directory'], 'media/sub'],
            'a directory and a file' => [['media/sub', 'directory'], ['media/sub', 'file'], 'media/sub'],
            'a file and a directory' => [['media/sub', 'file'], ['media/sub', 'directory'], 'media/sub'],
            'the media directory twice' => [['media', 'directory'], ['media', 'directory'], 'media'],
            'one place under two names' => [['media/first', 'file'], ['same/first', 'file'], 'same/first'],
        ] as $case => [[$firstPath, $firstKind], [$secondPath, $secondKind], $named]) {
            $writer = TarWriter::create($this->directory.'/media.tar');
            $writer->addFile('media/before', $this->directory.'/a', 0o644, 0);

            foreach ([[$firstPath, $firstKind], [$secondPath, $secondKind]] as [$path, $kind]) {
                'file' === $kind ? $writer->addFile($path, $this->directory.'/a', 0o644, 0) : $writer->addDirectory($path, 0o755, 0);
            }

            $writer->close();

            foreach (['verify' => $archive->verify(...), 'extract' => $archive->extract(...)] as $method => $read) {
                try {
                    $read($this->directory.'/media.tar');
                    self::fail($case.', '.$method);
                } catch (BackupFailed $backupFailed) {
                    self::assertSame(\sprintf('The media archive holds %s twice.', $named), $backupFailed->getMessage(), $case);
                    self::assertFileDoesNotExist($this->directory.'/target/before', 'Nothing is written before the whole archive is read.');
                }
            }
        }

        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addDirectory('media', 0o755, 0);
        $writer->addFile('media/a', $this->directory.'/a', 0o644, 0);
        $writer->addFile('media/ab', $this->directory.'/a', 0o644, 0);
        $writer->addDirectory('media/a-b', 0o755, 0);
        $writer->addFile('media/a-b/a', $this->directory.'/a', 0o644, 0);
        $writer->addDirectory('other', 0o755, 0);
        $writer->addFile('other/a', $this->directory.'/a', 0o644, 0);
        $writer->close();

        self::assertEquals(new MediaInventory(4, [], false), $archive->verify($this->directory.'/media.tar'), 'paths alike but apart, and the same path under another directory, without a manifest');

        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addFile('media/b', $this->directory.'/a', 0o644, 0);
        $writer->addDirectory('sibling', 0o755, 0);
        $writer->close();

        $siblings = new MediaArchive(['media' => $this->directory.'/target', 'sibling' => $this->directory.'/targetb']);
        self::assertSame(1, $siblings->verify($this->directory.'/media.tar')->files, 'a directory named as another one followed by a path of it');
    }

    public function testARestoredFileIsNeverWritableByOthersNorSetuid(): void
    {
        file_put_contents($this->directory.'/a', 'a');
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addFile('media/open', $this->directory.'/a', 0o666, 0);
        $writer->addFile('media/script', $this->directory.'/a', 0o777, 0);
        $writer->close();

        // The header of a third file, written by hand, asks for setuid, setgid and sticky bits.
        $tar = (string) file_get_contents($this->directory.'/media.tar');
        $header = substr($tar, 0, 512);
        $header = substr_replace($header, 'media/special'.str_repeat("\0", 100 - 13), 0, 100);
        $header = substr_replace($header, \sprintf('%07o', 0o7777)."\0", 100, 8);
        $header = substr_replace($header, '        ', 148, 8);
        $header = substr_replace($header, \sprintf('%06o', array_sum(array_map(ord(...), str_split($header))))."\0 ", 148, 8);

        $special = $header.substr($tar, 512, 512);
        file_put_contents($this->directory.'/media.tar', $special.$tar);

        self::assertSame(3, new MediaArchive(['media' => $this->directory.'/target'])->extract($this->directory.'/media.tar'));
        self::assertSame(0o664, fileperms($this->directory.'/target/open') & 0o7777);
        self::assertSame(0o775, fileperms($this->directory.'/target/script') & 0o7777);
        self::assertSame(0o775, fileperms($this->directory.'/target/special') & 0o7777);
    }

    public function testTheDirectoriesKeepTheirRestrictionsWhenTheyAreRestored(): void
    {
        $source = $this->directory.'/source';
        mkdir($source.'/private/inner', 0o700, true);
        mkdir($source.'/shared', 0o755);
        file_put_contents($source.'/private/inner/a.txt', 'a');
        chmod($source.'/private', 0o700);
        chmod($source.'/shared', 0o755);
        chmod($source, 0o750);
        new MediaArchive(['media' => $source])->write($this->directory.'/media.tar');

        $modes = [];
        new TarReader($this->directory.'/media.tar')->read(static function (TarEntry $entry) use (&$modes): void {
            $modes[$entry->name] = $entry->mode;
        });
        self::assertSame(0o750, $modes['media/'], 'The media directory is archived with its own mode.');

        $new = $this->directory.'/new';
        self::assertSame(1, new MediaArchive(['media' => $new])->extract($this->directory.'/media.tar'));
        self::assertSame([0o750, 0o700, 0o700, 0o755], [$this->mode($new), $this->mode($new.'/private'), $this->mode($new.'/private/inner'), $this->mode($new.'/shared')]);

        $existing = $this->directory.'/existing';
        mkdir($existing.'/private', 0o777, true);
        mkdir($existing.'/shared', 0o700);
        chmod($existing, 0o777);
        chmod($existing.'/private', 0o1777);
        chmod($existing.'/shared', 0o700);
        self::assertSame(1, new MediaArchive(['media' => $existing])->extract($this->directory.'/media.tar'));
        self::assertSame([0o750, 0o1700, 0o700], [$this->mode($existing), $this->mode($existing.'/private'), $this->mode($existing.'/shared')], 'An existing directory is narrowed, never widened.');

        chmod($source, 0o700);
        new MediaArchive(['media' => $source])->write($this->directory.'/closed.tar');
        chmod($existing, 0o701);
        new MediaArchive(['media' => $existing])->extract($this->directory.'/closed.tar');
        self::assertSame(0o700, $this->mode($existing), 'A right to enter it is taken back too.');

        chmod($source, 0o751);
        new MediaArchive(['media' => $source])->write($this->directory.'/entered.tar');
        new MediaArchive(['media' => $this->directory.'/entered'])->extract($this->directory.'/entered.tar');
        self::assertSame(0o751, $this->mode($this->directory.'/entered'));
    }

    public function testADirectoryArchivedWithoutItsOwnerRightsIsRestoredWithThem(): void
    {
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addDirectory('media', 0o7555, 0);
        $writer->addDirectory('media/locked', 0o050, 0);
        $writer->close();

        new MediaArchive(['media' => $this->directory.'/target'])->extract($this->directory.'/media.tar');

        self::assertSame([0o755, 0o750], [$this->mode($this->directory.'/target'), $this->mode($this->directory.'/target/locked')]);
    }

    #[RunInSeparateProcess]
    public function testARestoredFileIsReadableByItsOwnerAloneUntilItHasItsMode(): void
    {
        $previous = umask(0o022);
        file_put_contents($this->directory.'/secret', 'secret');
        file_put_contents($this->directory.'/public', 'public');
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addFile('media/private.txt', $this->directory.'/secret', 0o600, 0);
        $writer->addFile('media/public.txt', $this->directory.'/public', 0o644, 0);
        $writer->close();

        $target = $this->directory.'/target';
        mkdir($target);
        file_put_contents($target.'/private.txt', 'old');
        chmod($target.'/private.txt', 0o644);
        $seen = [];
        Chmods::$before = static function () use ($target, &$seen): void {
            foreach (Files::entries($target) as $name) {
                clearstatcache();
                $seen[] = [$name, file_get_contents($target.'/'.$name), fileperms($target.'/'.$name) & 0o777];
            }
        };

        try {
            self::assertSame(2, new MediaArchive(['media' => $target])->extract($this->directory.'/media.tar'));
        } finally {
            umask($previous);
        }

        self::assertNotSame([], $seen);

        foreach ($seen as [$name, $content, $mode]) {
            self::assertTrue('secret' !== $content || 0o600 === $mode, \sprintf('%s holds the secret with mode %04o.', $name, $mode));
        }

        self::assertSame(['private.txt', 'public.txt'], Files::entries($target), 'No temporary file is left.');
        self::assertSame([0o600, 0o644], [$this->mode($target.'/private.txt'), $this->mode($target.'/public.txt')]);
        self::assertSame('secret', file_get_contents($target.'/private.txt'));
    }

    #[RunInSeparateProcess]
    public function testAFileThatDoesNotTakeItsModeIsNotRestored(): void
    {
        file_put_contents($this->directory.'/a', 'a');
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addFile('media/a.txt', $this->directory.'/a', 0o644, 0);
        $writer->close();
        mkdir($this->directory.'/target');
        Chmods::$instead = static fn (): bool => true;

        try {
            new MediaArchive(['media' => $this->directory.'/target'])->extract($this->directory.'/media.tar');
            self::fail('The mode was not given.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The media file %s/target/a.txt cannot be given its mode 0644.', $this->directory), $backupFailed->getMessage());
        }

        self::assertSame([], Files::entries($this->directory.'/target'), 'Neither the file nor its temporary copy is left.');
    }

    #[RunInSeparateProcess]
    public function testADirectoryThatCannotBeGivenItsModeIsNamed(): void
    {
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addDirectory('media', 0o700, 0);
        $writer->close();
        mkdir($this->directory.'/target', 0o755);
        chmod($this->directory.'/target', 0o755);
        Chmods::$instead = static fn (): bool => false;

        try {
            new MediaArchive(['media' => $this->directory.'/target'])->extract($this->directory.'/media.tar');
            self::fail('The mode was refused.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The media directory %s/target cannot be given its mode 0700.', $this->directory), $backupFailed->getMessage());
        }
    }

    public function testAFileThatCannotTakeItsPlaceLeavesNoTemporaryFile(): void
    {
        file_put_contents($this->directory.'/a', 'a');
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addFile('media/a.txt', $this->directory.'/a', 0o644, 0);
        $writer->close();
        mkdir($this->directory.'/target/a.txt/in', 0o755, true);

        try {
            new MediaArchive(['media' => $this->directory.'/target'])->extract($this->directory.'/media.tar');
            self::fail('A directory holds the path.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The media file %s/target/a.txt cannot be written.', $this->directory), $backupFailed->getMessage());
        }

        self::assertSame(['a.txt'], Files::entries($this->directory.'/target'));
        self::assertDirectoryExists($this->directory.'/target/a.txt/in');
    }

    #[RunInSeparateProcess]
    public function testAFileIsNeverWrittenOutsideItsDirectory(): void
    {
        $written = false;
        Chmods::$before = static function () use (&$written): void {
            $written = true;
        };
        file_put_contents($this->directory.'/a', 'a');
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addFile('media/a.txt', $this->directory.'/a', 0o644, 0);
        $writer->close();
        mkdir($this->directory.'/target', 0o555);
        chmod($this->directory.'/target', 0o555);
        $before = Files::glob(sys_get_temp_dir().'/.phil-media-*');

        try {
            new MediaArchive(['media' => $this->directory.'/target'])->extract($this->directory.'/media.tar');
            self::fail('The directory cannot be written.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The media file %s/target/a.txt cannot be written.', $this->directory), $backupFailed->getMessage());
        } finally {
            chmod($this->directory.'/target', 0o755);
        }

        self::assertFalse($written, 'Nothing is copied into the temporary file the system gave elsewhere.');
        self::assertSame($before, Files::glob(sys_get_temp_dir().'/.phil-media-*'), 'The temporary file the system gave elsewhere is removed.');
        self::assertSame([], Files::entries($this->directory.'/target'));
    }

    public function testAColonAfterTheFirstLetterIsNotADriveLetter(): void
    {
        file_put_contents($this->directory.'/a', 'a');
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addFile('media/ab:c', $this->directory.'/a', 0o644, 0);
        $writer->addFile('media/1:c', $this->directory.'/a', 0o644, 0);
        $writer->addFile('media/x/ab:', $this->directory.'/a', 0o644, 0);
        $writer->close();

        self::assertSame(3, new MediaArchive(['media' => $this->directory.'/target'])->extract($this->directory.'/media.tar'));
        self::assertFileExists($this->directory.'/target/ab:c');
    }

    public function testNoDirectoryIsCreatedThroughALinkOutOfTheMediaDirectory(): void
    {
        file_put_contents($this->directory.'/a', 'a');
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addFile('media/out/deep/er/a.txt', $this->directory.'/a', 0o644, 0);
        $writer->close();

        $target = $this->directory.'/target';
        mkdir($target);
        mkdir($this->directory.'/elsewhere');
        symlink($this->directory.'/elsewhere', $target.'/out');

        try {
            new MediaArchive(['media' => $target])->extract($this->directory.'/media.tar');
            self::fail('A linked directory leads out.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame('The media path media/out/deep/er/a.txt leads out of its directory through a link.', $backupFailed->getMessage());
        }

        self::assertDirectoryDoesNotExist($this->directory.'/elsewhere/deep', 'Nothing is created before the path is confined.');

        mkdir($this->directory.'/target-private');
        unlink($target.'/out');
        symlink($this->directory.'/target-private', $target.'/out');

        try {
            new MediaArchive(['media' => $target])->extract($this->directory.'/media.tar');
            self::fail('A directory whose name starts as the media directory is not inside it.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame('The media path media/out/deep/er/a.txt leads out of its directory through a link.', $backupFailed->getMessage());
        }

        self::assertSame([], Files::entries($this->directory.'/target-private'));
    }

    public function testAMissingMediaDirectoryIsCreatedWithItsSubdirectories(): void
    {
        file_put_contents($this->directory.'/a', 'a');
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addFile('media/a/b/c.txt', $this->directory.'/a', 0o644, 0);
        $writer->close();

        self::assertSame(1, new MediaArchive(['media' => $this->directory.'/new/target'])->extract($this->directory.'/media.tar'));
        self::assertFileExists($this->directory.'/new/target/a/b/c.txt');
        self::assertSame([0o700, 0o700], [$this->mode($this->directory.'/new/target/a'), $this->mode($this->directory.'/new/target/a/b')], "A directory the archive gives no mode to is its owner's alone.");
    }

    public function testAnArchiveCutAfterItsFirstEmptyBlockIsRefused(): void
    {
        $source = $this->directory.'/source';
        mkdir($source);
        file_put_contents($source.'/a.txt', 'a');
        $archive = new MediaArchive(['media' => $source]);
        $archive->write($this->directory.'/media.tar');
        file_put_contents($this->directory.'/cut.tar', substr((string) file_get_contents($this->directory.'/media.tar'), 0, -512));
        $target = new MediaArchive(['media' => $this->directory.'/target']);

        foreach (['verify' => $target->verify(...), 'extract' => $target->extract(...)] as $method => $read) {
            try {
                $read($this->directory.'/cut.tar');
                self::fail($method);
            } catch (BackupFailed $backupFailed) {
                self::assertSame(\sprintf('The archive %s/cut.tar is damaged.', $this->directory), $backupFailed->getMessage(), $method);
            }
        }

        self::assertDirectoryDoesNotExist($this->directory.'/target', 'Nothing is written from a cut archive.');
        self::assertSame(1, $target->extract($this->directory.'/media.tar'));
    }

    public function testEachDirectoryIsArchivedBeforeItsEntriesSortedByName(): void
    {
        $source = $this->directory.'/source';
        mkdir($source.'/a/z', 0o755, true);
        mkdir($source.'/b');
        file_put_contents($source.'/a-c.txt', '');
        file_put_contents($source.'/a/z/deep.txt', '');
        file_put_contents($source.'/a/y.txt', '');
        file_put_contents($source.'/B.txt', '');
        file_put_contents($source.'/b/x.txt', '');
        file_put_contents($source.'/a.txt', '');

        $archive = new MediaArchive(['media' => $source]);
        self::assertEquals(new MediaInventory(6), $archive->write($this->directory.'/media.tar'));

        $names = [];
        new TarReader($this->directory.'/media.tar')->read(static function (TarEntry $entry) use (&$names): void {
            $names[] = $entry->name;
        });
        self::assertSame(['media/', 'media/B.txt', 'media/a/', 'media/a/y.txt', 'media/a/z/', 'media/a/z/deep.txt', 'media/a-c.txt', 'media/a.txt', 'media/b/', 'media/b/x.txt', MediaManifest::NAME], $names, 'Byte order, each directory followed by what it holds.');

        $archive->write($this->directory.'/again.tar');
        self::assertFileEquals($this->directory.'/media.tar', $this->directory.'/again.tar', 'The same files give the same archive.');
    }

    public function testADirectoryThatCannotBeCreatedOrReadIsNamed(): void
    {
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addDirectory('media/sub', 0o755, 0);
        $writer->close();
        file_put_contents($this->directory.'/file', '');

        try {
            new MediaArchive(['media' => $this->directory.'/file'])->extract($this->directory.'/media.tar');
            self::fail('A file where a directory goes.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The media directory %s/file/sub cannot be created.', $this->directory), $backupFailed->getMessage());
        }

        if (0 === fileowner($this->directory)) {
            self::markTestSkipped('root reads every directory.');
        }

        mkdir($this->directory.'/locked/inner', 0o755, true);
        chmod($this->directory.'/locked/inner', 0o000);

        try {
            new MediaArchive(['media' => $this->directory.'/locked'])->write($this->directory.'/locked.tar');
            self::fail('An unreadable directory.');
        } catch (BackupFailed $backupFailed) {
            self::assertStringStartsWith(\sprintf('The media directory %s/locked cannot be read whole: ', $this->directory), $backupFailed->getMessage());
        }
    }

    public function testAMediaNameIsAPlainWord(): void
    {
        new MediaArchive(['up_loads-2' => '/a', 'B' => '/b']);

        foreach (['', 'up loads', 'a/b', '../x', "a\n"] as $name) {
            try {
                new MediaArchive([$name => '/x']);
                self::fail($name);
            } catch (InvalidBackupValue $invalidBackupValue) {
                self::assertSame(\sprintf('The media name "%s" holds characters other than letters, digits, "-" and "_".', $name), $invalidBackupValue->getMessage());
            }
        }
    }

    public function testTheManifestHoldsTheDigestOfEveryFileByEscapedPath(): void
    {
        $source = $this->directory.'/source';
        mkdir($source.'/sub', 0o755, true);
        file_put_contents($source."/100%\n\r.txt", 'odd');
        file_put_contents($source.'/sub/b.txt', 'b');
        $archive = new MediaArchive(['media' => $source]);

        self::assertEquals(new MediaInventory(2), $archive->write($this->directory.'/media.tar'));
        self::assertSame(
            "phil-media-manifest 1\nfile ".hash('sha256', 'odd')." media/100%25%0A%0D.txt\nfile ".hash('sha256', 'b')." media/sub/b.txt\n",
            $this->manifest($this->directory.'/media.tar'),
        );
        self::assertEquals(new MediaInventory(2), $archive->verify($this->directory.'/media.tar'));

        $target = new MediaArchive(['media' => $this->directory.'/target']);
        self::assertSame(2, $target->extract($this->directory.'/media.tar'));
        self::assertSame(0, $target->prune($this->directory.'/media.tar'));
        self::assertSame(['100%'."\n\r".'.txt', 'sub'], Files::entries($this->directory.'/target'), 'The manifest is never restored.');
    }

    #[RunInSeparateProcess]
    public function testAFileRemovedWhileTheTreeIsArchivedIsNotedAndSkipped(): void
    {
        $source = $this->directory.'/source';
        mkdir($source);

        foreach (['a', 'b', 'c', 'd'] as $name) {
            file_put_contents($source.'/'.$name.'.pdf', $name);
        }

        Vanishing::$beforeStat = static function (string $path) use ($source): void {
            if ($source.'/a.pdf' === $path) {
                unlink($source.'/b.pdf');
            }
        };
        Vanishing::$afterStat = static function (string $path) use ($source): void {
            if ($source.'/c.pdf' === $path) {
                unlink($path);
            }
        };

        $archive = new MediaArchive(['media' => $source]);
        $inventory = $archive->write($this->directory.'/media.tar');

        self::assertEquals(new MediaInventory(2, ['media/b.pdf', 'media/c.pdf']), $inventory, 'One gone before its kind was known, one between its listing and its reading.');
        self::assertSame(4, $inventory->inventoried());
        self::assertSame(
            "phil-media-manifest 1\nfile ".hash('sha256', 'a')." media/a.pdf\nvanished media/b.pdf\nvanished media/c.pdf\nfile ".hash('sha256', 'd')." media/d.pdf\n",
            $this->manifest($this->directory.'/media.tar'),
        );
        self::assertEquals($inventory, $archive->verify($this->directory.'/media.tar'), 'The archive keeps what vanished.');
    }

    #[RunInSeparateProcess]
    public function testADirectoryRemovedWhileTheTreeIsArchivedIsNotedAndSkipped(): void
    {
        $source = $this->directory.'/source';
        $other = $this->directory.'/other';

        foreach (['early', 'gone/inner'] as $directory) {
            mkdir($source.'/'.$directory, 0o755, true);
        }

        mkdir($other);

        foreach (['a.pdf', 'early/x.pdf', 'gone/y.pdf', 'gone/inner/w.pdf', 'z.pdf'] as $file) {
            file_put_contents($source.'/'.$file, $file);
        }

        Vanishing::$beforeStat = static function (string $path) use ($source): void {
            if ($source.'/a.pdf' === $path) {
                Files::remove($source.'/early');
            }
        };
        Vanishing::$beforeScandir = static function (string $path) use ($source, $other): void {
            if (\in_array($path, [$source.'/gone', $other], true)) {
                Files::remove($path);
            }
        };

        $archive = new MediaArchive(['media' => $source, 'other' => $other]);
        $inventory = $archive->write($this->directory.'/media.tar');

        self::assertEquals(new MediaInventory(2, ['media/early', 'media/gone/']), $inventory, 'One gone before its kind was known, as a file; one between its listing and its own, as a directory.');
        self::assertSame(3, $inventory->inventoried(), 'A directory that vanished counts for nothing.');
        self::assertSame(
            "phil-media-manifest 1\nfile ".hash('sha256', 'a.pdf')." media/a.pdf\nvanished media/early\nvanished media/gone/\nfile ".hash('sha256', 'z.pdf')." media/z.pdf\n",
            $this->manifest($this->directory.'/media.tar'),
        );

        $names = [];
        new TarReader($this->directory.'/media.tar')->read(static function (TarEntry $entry) use (&$names): void {
            $names[] = $entry->name;
        });
        self::assertSame(['media/', 'media/a.pdf', 'media/z.pdf', 'other/', MediaManifest::NAME], $names, 'A directory removed before its listing is archived empty.');
        self::assertEquals($inventory, $archive->verify($this->directory.'/media.tar'), 'The archive keeps what vanished.');

        $target = $this->directory.'/target';
        mkdir($target.'/stale', 0o755, true);
        file_put_contents($target.'/stale/old.pdf', 'old');
        Vanishing::$beforeScandir = static function (string $path) use ($target): void {
            if ($target.'/stale' === $path) {
                Files::remove($path);
            }
        };

        self::assertSame(0, new MediaArchive(['media' => $target, 'other' => $this->directory.'/target-other'])->prune($this->directory.'/media.tar'), 'A directory removed while it is pruned leaves nothing to prune.');
        self::assertDirectoryDoesNotExist($target.'/stale');
    }

    public function testAnArchiveWithoutAManifestIsRefusedWhenOneIsRequired(): void
    {
        file_put_contents($this->directory.'/a', 'a');
        $writer = TarWriter::create($this->directory.'/media.tar');
        $writer->addDirectory('media', 0o755, 0);
        $writer->addFile('media/a', $this->directory.'/a', 0o644, 0);
        $writer->close();

        self::assertEquals(new MediaInventory(1, [], false), new MediaArchive(['media' => $this->directory.'/target'])->verify($this->directory.'/media.tar'), 'Read by default.');

        $archive = new MediaArchive(['media' => $this->directory.'/target'], requireManifest: true);

        foreach (['verify' => $archive->verify(...), 'extract' => $archive->extract(...)] as $method => $read) {
            try {
                $read($this->directory.'/media.tar');
                self::fail($method);
            } catch (BackupFailed $backupFailed) {
                self::assertSame(\sprintf('The media archive %s/media.tar holds no manifest: written by an earlier release, it cannot show that no file was replaced or removed, and this configuration requires one.', $this->directory), $backupFailed->getMessage());
            }
        }

        self::assertDirectoryDoesNotExist($this->directory.'/target', 'Nothing is written.');

        $archive->write($this->directory.'/new.tar');
        self::assertEquals(new MediaInventory(0), $archive->verify($this->directory.'/new.tar'), 'An archive with its manifest passes.');
    }

    public function testAFileStillThereThatCannotBeReadFailsTheArchive(): void
    {
        $source = $this->directory.'/source';
        mkdir($source);
        file_put_contents($source.'/locked.pdf', 'locked');
        chmod($source.'/locked.pdf', 0o000);

        if (is_readable($source.'/locked.pdf')) {
            self::markTestSkipped('This user reads every file.');
        }

        try {
            new MediaArchive(['media' => $source])->write($this->directory.'/media.tar');
            self::fail('A read error is not a file that vanished.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The media file %s/locked.pdf is there but cannot be read.', $source), $backupFailed->getMessage());
        }

        self::assertSame(['source'], Files::entries($this->directory), 'Nothing is left behind.');
    }

    public function testAFileReplacedByAnotherOfTheSameSizeIsNamedBeforeTheRestore(): void
    {
        file_put_contents($this->directory.'/poster', 'same size');
        $listed = 'file '.hash('sha256', 'the rules').' media/rules.pdf';
        $this->archive(['media/poster.pdf' => 'same size'], "phil-media-manifest 1\n".$listed."\n");
        $archive = new MediaArchive(['media' => $this->directory.'/target']);

        foreach (['verify' => $archive->verify(...), 'extract' => $archive->extract(...)] as $method => $read) {
            try {
                $read($this->directory.'/media.tar');
                self::fail($method);
            } catch (BackupFailed $backupFailed) {
                self::assertSame(\sprintf('The media archive %s/media.tar does not match its manifest: media/rules.pdf is missing from the archive; media/poster.pdf is not in the manifest.', $this->directory), $backupFailed->getMessage());
            }
        }

        self::assertDirectoryDoesNotExist($this->directory.'/target', 'Nothing is written before the archive matches its manifest.');
    }

    public function testEveryMismatchWithTheManifestHasItsReason(): void
    {
        $this->archive(
            ['media/a' => 'a', 'media/b' => 'b', 'media/c' => 'c', 'media/d' => 'd'],
            "phil-media-manifest 1\n"
            .'file '.hash('sha256', 'a')." media/a\n"
            .'file '.hash('sha256', 'not b')." media/b\n"
            .'file '.hash('sha256', 'a')." media/a\n"
            .'vanished media/'."c\n"
            .'vanished media/'."gone\n"
            .'vanished media/'."gone\n"
            .'file '.hash('sha256', 'd').' media/'."d\n",
        );

        $this->expectExceptionMessageIsOrContains(\sprintf('The media archive %s/media.tar does not match its manifest: media/b differs from its manifest; media/a is listed twice in the manifest; media/c is in the archive, though its manifest says it vanished; media/gone is listed twice in the manifest.', $this->directory));
        new MediaArchive(['media' => $this->directory.'/target'])->verify($this->directory.'/media.tar');
    }

    public function testAFileTheManifestSaysVanishedIsKnownAtTheRestore(): void
    {
        $this->archive(['media/a' => 'a'], "phil-media-manifest 1\nfile ".hash('sha256', 'a')." media/a\nvanished media/%25%0A%0D\n");
        $archive = new MediaArchive(['media' => $this->directory.'/target']);

        self::assertEquals(new MediaInventory(1, ["media/%\n\r"]), $archive->verify($this->directory.'/media.tar'));
        self::assertSame(1, $archive->extract($this->directory.'/media.tar'));
    }

    public function testTenMismatchesAreNamedAndTheRestCounted(): void
    {
        $archive = new MediaArchive(['media' => $this->directory.'/target']);

        foreach ([10 => '', 11 => '; and 1 more'] as $count => $more) {
            $manifest = "phil-media-manifest 1\n";
            $named = [];

            for ($i = 1; $i <= $count; ++$i) {
                $manifest .= 'file '.hash('sha256', '').' media/'.$i."\n";
                $named[] = 'media/'.$i.' is missing from the archive';
            }

            $this->archive([], $manifest);

            try {
                $archive->verify($this->directory.'/media.tar');
                self::fail((string) $count);
            } catch (BackupFailed $backupFailed) {
                self::assertSame(\sprintf('The media archive %s/media.tar does not match its manifest: %s%s.', $this->directory, implode('; ', \array_slice($named, 0, 10)), $more), $backupFailed->getMessage());
            }
        }
    }

    public function testADamagedManifestIsRefused(): void
    {
        $archive = new MediaArchive(['media' => $this->directory.'/target']);
        $digest = hash('sha256', '');
        $longest = str_repeat('p', 836 - 70);

        $this->archive([], "phil-media-manifest 1\nfile ".$digest.' '.$longest."\n");

        try {
            $archive->verify($this->directory.'/media.tar');
            self::fail('The longest line is read whole.');
        } catch (BackupFailed $backupFailed) {
            self::assertSame(\sprintf('The media archive %s/media.tar does not match its manifest: %s is missing from the archive.', $this->directory, $longest), $backupFailed->getMessage());
        }

        foreach ([
            'no header' => '',
            'another version' => "phil-media-manifest 2\n",
            'a header too long' => "phil-media-manifest 1 \n",
            'an empty line' => "phil-media-manifest 1\n\n",
            'an unknown kind' => "phil-media-manifest 1\ndirectory media/a\n",
            'a digest in capitals' => "phil-media-manifest 1\nfile ".strtoupper($digest)." media/a\n",
            'a short digest' => "phil-media-manifest 1\nfile ".substr($digest, 1)." media/a\n",
            'no path' => "phil-media-manifest 1\nfile ".$digest." \n",
            'a line longer than any path' => "phil-media-manifest 1\nfile ".$digest.' '.$longest."p\n",
            'text before the kind' => "phil-media-manifest 1\n file ".$digest." media/a\n",
        ] as $case => $manifest) {
            $this->archive([], $manifest);

            try {
                $archive->verify($this->directory.'/media.tar');
                self::fail($case);
            } catch (BackupFailed $backupFailed) {
                self::assertSame(\sprintf('The manifest of the media archive %s/media.tar is damaged.', $this->directory), $backupFailed->getMessage(), $case);
            }
        }
    }

    public function testNothingFollowsTheManifest(): void
    {
        foreach (['a file' => 'media/a', 'a directory' => 'media/a/', 'a second manifest' => MediaManifest::NAME] as $case => $after) {
            $writer = TarWriter::create($this->directory.'/media.tar');
            $writer->addStream(MediaManifest::NAME, $this->stream("phil-media-manifest 1\n"), MediaManifest::NAME, 0o600, 0);
            str_ends_with($after, '/') ? $writer->addDirectory($after, 0o700, 0) : $writer->addStream($after, $this->stream(''), $after, 0o600, 0);
            $writer->close();

            try {
                new MediaArchive(['media' => $this->directory.'/target'])->verify($this->directory.'/media.tar');
                self::fail($case);
            } catch (BackupFailed $backupFailed) {
                self::assertSame(\sprintf('The media archive %s/media.tar holds %s after its manifest.', $this->directory, rtrim($after, '/')), $backupFailed->getMessage(), $case);
            }
        }
    }

    public function testTheArchiveVerifiedIsTheOneExtracted(): void
    {
        [$media, $archive] = $this->archiveOf('verified');
        [, $other] = $this->archiveOf('replaced');
        unlink($this->directory.'/uploads/a');

        self::assertSame(1, $media->extract(ChangingArchive::of($archive, $other)));

        self::assertSame('verified', file_get_contents($this->directory.'/uploads/a'));
    }

    public function testAFileCutShortDuringTheRestoreLeavesTheOneInPlace(): void
    {
        [$media, $archive] = $this->archiveOf(str_repeat('y', 700));
        file_put_contents($this->directory.'/uploads/a', 'in place');
        $changing = ChangingArchive::of($archive);
        // The header of the directory, then the one of the file and its content but for a byte.
        ChangingArchive::$rewound = substr($archive, 0, 1024 + 699);

        try {
            $media->extract($changing);
            self::fail('A byte is missing.');
        } catch (BackupFailed $backupFailed) {
            self::assertStringContainsString('was not copied whole', $backupFailed->getMessage());
        }

        self::assertSame(['a'], Files::entries($this->directory.'/uploads'));
        self::assertSame('in place', file_get_contents($this->directory.'/uploads/a'));
    }

    public function testAnArchiveOfMoreEntriesThanAllowedIsNeitherWrittenNorRead(): void
    {
        $this->archiveOf('a');
        mkdir($this->directory.'/uploads/empty');
        // The media directory, a file and a directory.
        $enough = new MediaArchive(['uploads' => $this->directory.'/uploads'], maxEntries: 3);
        $enough->write($this->directory.'/media.tar');
        self::assertSame(1, $enough->verify($this->directory.'/media.tar')->files);
        self::assertSame(0, $enough->prune($this->directory.'/media.tar'));

        $small = new MediaArchive(['uploads' => $this->directory.'/uploads'], maxEntries: 2);

        foreach ([
            'write' => fn (): mixed => $small->write($this->directory.'/small.tar'),
            'verify' => fn (): mixed => $small->verify($this->directory.'/media.tar'),
            'extract' => fn (): mixed => $small->extract($this->directory.'/media.tar'),
            'prune' => fn (): mixed => $small->prune($this->directory.'/media.tar'),
        ] as $case => $call) {
            try {
                $call();
                self::fail($case);
            } catch (BackupFailed $backupFailed) {
                self::assertSame('The media archive holds more than 2 files and directories, the most the configuration allows.', $backupFailed->getMessage(), $case);
            }
        }

        self::assertFileDoesNotExist($this->directory.'/small.tar');
    }

    public function testTheMostEntriesIsAMillionByDefaultAndAtLeastOne(): void
    {
        self::assertTrue(new MediaArchive([], maxEntries: 1)->isEmpty());
        self::assertSame(1_000_000, new ReflectionParameter([MediaArchive::class, '__construct'], 'maxEntries')->getDefaultValue());

        $this->expectException(InvalidBackupValue::class);
        $this->expectExceptionMessageIsOrContains('The most entries a media archive holds is at least 1.');
        new MediaArchive([], maxEntries: 0);
    }

    /**
     * The archive of `uploads`, which holds the content as its one file `a`.
     *
     * @return array{MediaArchive, string}
     */
    private function archiveOf(string $content): array
    {
        if (!is_dir($this->directory.'/uploads')) {
            mkdir($this->directory.'/uploads');
        }

        file_put_contents($this->directory.'/uploads/a', $content);
        $media = new MediaArchive(['uploads' => $this->directory.'/uploads']);
        $media->write($this->directory.'/media.tar');

        return [$media, (string) file_get_contents($this->directory.'/media.tar')];
    }

    /**
     * Writes `media.tar` with the files given, by archive path, then the manifest given.
     *
     * @param array<string, string> $files
     */
    private function archive(array $files, string $manifest): void
    {
        $writer = TarWriter::create($this->directory.'/media.tar');

        foreach ($files as $path => $content) {
            $writer->addStream($path, $this->stream($content), $path, 0o644, 0);
        }

        $writer->addStream(MediaManifest::NAME, $this->stream($manifest), MediaManifest::NAME, 0o600, 0);
        $writer->close();
    }

    /**
     * @return resource
     */
    private function stream(string $content)
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    private function manifest(string $archive): string
    {
        $manifest = '';
        new TarReader($archive)->read(function (TarEntry $entry, Closure $copy) use (&$manifest): void {
            if (MediaManifest::NAME === $entry->name) {
                $copy($this->directory.'/manifest');
                $manifest = (string) file_get_contents($this->directory.'/manifest');
                unlink($this->directory.'/manifest');
            }
        });

        return $manifest;
    }

    private function mode(string $path): int
    {
        clearstatcache();

        return fileperms($path) & 0o7777;
    }
}
