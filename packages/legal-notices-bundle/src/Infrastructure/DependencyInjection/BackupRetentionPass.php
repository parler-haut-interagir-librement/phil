<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\Backup\Backups;
use Phil\Backup\Rotation\RotationPolicy;
use Phil\LegalNotices\BackupRotation;
use Phil\LegalNotices\ChainedRetentionDurations;
use Phil\LegalNotices\Contract\RetentionDurations;
use Phil\LegalNotices\Exception\InvalidLegalNotice;
use Phil\LegalNoticesBundle\Infrastructure\Backup\BackupRetentionDurations;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Reads the rotation of `phil/backup-bundle` into the retention of the backups, after every extension is loaded, and
 * lists it after the other retention periods. The rotation is read from the service definitions, by their class names:
 * the bundle does not need `phil/backup` to be installed. Without a rotation service the backups are never removed, and
 * the policy says so. A rotation whose period cannot be written fails the build rather than the page of the policy.
 */
final readonly class BackupRetentionPass implements CompilerPassInterface
{
    /** Whether the configuration turned the backups on, rather than leave them to the presence of the backup bundle. */
    public const string REQUIRED = 'phil_legal_notices.retention.backups.required';

    public const string BACKUPS = Backups::class;

    public const string ROTATION_POLICY = RotationPolicy::class;

    private const string INNER = '.phil_legal_notices.retention.inner';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $required = $container->hasParameter(self::REQUIRED) && true === $container->getParameter(self::REQUIRED);

        if ($container->hasParameter(self::REQUIRED)) {
            $container->getParameterBag()->remove(self::REQUIRED);
        }

        if (!$container->hasDefinition(BackupRetentionDurations::class)) {
            return;
        }

        if (!$container->hasDefinition(self::BACKUPS)) {
            if ($required) {
                throw new InvalidConfigurationException('phil_legal_notices.retention.backups.enabled needs phil/backup-bundle, whose rotation it reads.');
            }

            $container->removeDefinition(BackupRetentionDurations::class);

            return;
        }

        $definition = $container->getDefinition(BackupRetentionDurations::class);
        $rotation = $definition->getArgument(0);
        \assert($rotation instanceof Definition);
        $rotation->setArguments([...$this->counts($container), $rotation->getArgument('$interval')]);
        $this->check($container, $definition);
        $this->chain($container);
    }

    /**
     * The four counts of the rotation, in the order of its constructor — last, daily, weekly, monthly —, or none.
     *
     * @return list<int>
     */
    private function counts(ContainerBuilder $container): array
    {
        if (!$container->hasDefinition(self::ROTATION_POLICY)) {
            return [0, 0, 0, 0];
        }

        $arguments = $container->getDefinition(self::ROTATION_POLICY)->getArguments();
        $counts = [];

        foreach ([0, 1, 2, 3] as $index) {
            $count = $container->getParameterBag()->resolveValue($arguments[$index] ?? 0);
            $counts[] = \is_int($count) ? $count : throw new InvalidConfigurationException('phil_legal_notices.retention.backups cannot read the rotation of phil/backup-bundle: its counts are not integers.');
        }

        return $counts;
    }

    private function check(ContainerBuilder $container, Definition $definition): void
    {
        $rotation = $definition->getArgument(0);
        \assert($rotation instanceof Definition);
        /** @var array{int, int, int, int, string} $arguments */
        $arguments = $container->getParameterBag()->resolveValue($rotation->getArguments());
        /** @var array{string, string, array<string, string>} $line */
        $line = $container->getParameterBag()->resolveValue(\array_slice($definition->getArguments(), 1));

        try {
            new BackupRotation(...$arguments)->retention(...$line);
        } catch (InvalidLegalNotice $invalidLegalNotice) {
            throw new InvalidConfigurationException('phil_legal_notices.retention.backups: '.$invalidLegalNotice->getMessage(), previous: $invalidLegalNotice);
        }
    }

    private function chain(ContainerBuilder $container): void
    {
        $backups = new Reference(BackupRetentionDurations::class);

        if ($container->hasAlias(RetentionDurations::class)) {
            $inner = new Reference((string) $container->getAlias(RetentionDurations::class));
        } elseif ($container->hasDefinition(RetentionDurations::class)) {
            // The alias set below replaces the definition it is named after.
            $container->setDefinition(self::INNER, $container->getDefinition(RetentionDurations::class));
            $inner = new Reference(self::INNER);
        } else {
            $container->setAlias(RetentionDurations::class, BackupRetentionDurations::class);

            return;
        }

        $container->register(ChainedRetentionDurations::class, ChainedRetentionDurations::class)->setArguments([[$inner, $backups]]);
        $container->setAlias(RetentionDurations::class, ChainedRetentionDurations::class);
    }
}
