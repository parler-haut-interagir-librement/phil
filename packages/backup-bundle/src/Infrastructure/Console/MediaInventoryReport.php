<?php

declare(strict_types=1);

namespace Phil\BackupBundle\Infrastructure\Console;

use Phil\Backup\Media\MediaInventory;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * What `phil:backup:create` and `phil:backup:verify` say of a media archive: the files it holds of those inventoried,
 * then each file removed after its directory was listed, which the backup does not hold.
 *
 * @internal used by `CreateBackupCommand` and `VerifyBackupCommand`
 */
final class MediaInventoryReport
{
    /**
     * @param string $archive the sentence that names the archive, completed by its count
     */
    public static function write(OutputInterface $output, string $archive, MediaInventory $inventory): void
    {
        $output->writeln($inventory->manifest
            ? \sprintf('%s: %d of %d inventoried file(s).', $archive, $inventory->files, $inventory->inventoried())
            : \sprintf('%s: %d file(s); written by an earlier release, without a manifest, it does not say which files were removed while it was written.', $archive, $inventory->files));

        foreach ($inventory->vanished as $path) {
            $output->writeln(\sprintf('The media file %s was removed while the archive was written; the backup does not hold it.', $path));
        }
    }
}
