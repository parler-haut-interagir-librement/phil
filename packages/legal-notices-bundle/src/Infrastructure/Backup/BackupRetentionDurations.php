<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Infrastructure\Backup;

use Override;
use Phil\LegalNotices\BackupRotation;
use Phil\LegalNotices\Contract\RetentionDurations;

/**
 * The retention period of the backups, drawn from the rotation of `phil/backup-bundle` when the container is built: one
 * line of the privacy policy, named `${retention.<id>}` in its body.
 */
final readonly class BackupRetentionDurations implements RetentionDurations
{
    /**
     * @param array<string, string> $labels what the backups keep, by locale
     */
    public function __construct(
        private BackupRotation $rotation,
        private string $id,
        private string $label,
        private array $labels = [],
    ) {
    }

    #[Override]
    public function durations(): array
    {
        return [$this->rotation->retention($this->id, $this->label, $this->labels)];
    }
}
