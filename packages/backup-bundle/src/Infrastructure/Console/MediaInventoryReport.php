<?php

declare(strict_types=1);

namespace Phil\BackupBundle\Infrastructure\Console;

use Phil\Backup\Media\MediaInventory;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * What `phil:backup:create` and `phil:backup:verify` say of a media archive: the files it holds of those inventoried,
 * then the first files and directories removed after their directory was listed, which the backup does not hold, and
 * how many more, so that a tree removed during the backup does not flood the output.
 *
 * @internal used by `CreateBackupCommand` and `VerifyBackupCommand`
 */
final class MediaInventoryReport
{
    /**
     * The most removed paths named; the rest are counted, as `phil/backup` counts the mismatches past ten.
     */
    private const int NAMED_VANISHED = 10;

    /**
     * @param string $archive the sentence that names the archive, completed by its count
     */
    public static function write(OutputInterface $output, string $archive, MediaInventory $inventory): void
    {
        $output->writeln($inventory->manifest
            ? \sprintf('%s: %d of %d inventoried file(s).', $archive, $inventory->files, $inventory->inventoried())
            : \sprintf('%s: %d file(s); written by an earlier release, without a manifest, it does not say which files were removed while it was written.', $archive, $inventory->files));

        foreach (\array_slice($inventory->vanished, 0, self::NAMED_VANISHED) as $path) {
            $output->writeln(str_ends_with($path, '/')
                ? \sprintf('The media directory %s was removed while the archive was written; the backup does not hold it.', rtrim($path, '/'))
                : \sprintf('The media file %s was removed while the archive was written; the backup does not hold it.', $path));
        }

        $more = \count($inventory->vanished) - self::NAMED_VANISHED;

        if ($more > 0) {
            $output->writeln(\sprintf('And %d more removed while the archive was written.', $more));
        }
    }
}
