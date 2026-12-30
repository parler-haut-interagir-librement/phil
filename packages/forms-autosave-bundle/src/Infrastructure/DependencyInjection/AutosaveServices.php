<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Infrastructure\DependencyInjection;

use Phil\FormsAutosaveBundle\Application\Contract\DraftOwner;
use Phil\FormsAutosaveBundle\Application\Contract\DraftSealer;
use Phil\FormsAutosaveBundle\Application\Contract\DraftStore;
use Phil\FormsAutosaveBundle\Application\DraftKeys;
use Phil\FormsAutosaveBundle\Application\Drafts;
use Phil\FormsAutosaveBundle\Application\PlainSealer;
use Phil\FormsAutosaveBundle\Infrastructure\Console\PurgeCommand;
use Phil\FormsAutosaveBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\FormsAutosaveBundle\Infrastructure\Doctrine\DoctrineDraftStore;
use Phil\FormsAutosaveBundle\Infrastructure\Form\AutosaveLabels;
use Phil\FormsAutosaveBundle\Infrastructure\Form\AutosaveTypeExtension;
use Phil\FormsAutosaveBundle\Infrastructure\Http\DoneCookie;
use Phil\FormsAutosaveBundle\Infrastructure\Http\DraftController;
use Phil\FormsAutosaveBundle\Infrastructure\Http\DraftRequest;
use Phil\FormsAutosaveBundle\Infrastructure\Memory\InMemoryDraftStore;
use Phil\FormsAutosaveBundle\Infrastructure\Privacy\DraftsPrivacy;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The bundle's services: the keys, the labels, the form type extension and the cookie of submitted drafts; with the
 * server store, the store — on Doctrine, with the listener that gives its keys the binary collation —, the sealer in
 * clear when encryption is off, the drafts, the check of the controller's requests, the endpoints, the purge
 * command and, when `phil/privacy-bundle` is installed, its module. The owner and the encrypting sealer are completed by `ServerStorePass`, the latter from the parameters of
 * the master key and its KMS.
 *
 * @phpstan-type ServerConfig array{enabled: bool, store: string, connection: string, encrypt: bool, key: ?string, kms: ?string, max_bytes: int, owner: ?string}
 * @phpstan-type AutosaveConfig array{secret: string, previous_secrets: list<string>, ttl: int, debounce: int, max_bytes: int, server: ServerConfig}
 */
final class AutosaveServices
{
    /** The master key that seals drafts on the server, or null; read by `ServerStorePass`. */
    public const string KEY = 'phil_forms_autosave.server.key';

    /** The service of the KMS that holds it, or null for the default client; read by `ServerStorePass`. */
    public const string KMS = 'phil_forms_autosave.server.kms';

    private function __construct()
    {
    }

    /**
     * @param AutosaveConfig $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $server = $config['server'];
        $optional = ContainerInterface::NULL_ON_INVALID_REFERENCE;

        if (null !== $server['owner']) {
            $container->setAlias(DraftOwner::class, $server['owner']);
        }

        $container->register(DraftKeys::class, DraftKeys::class)->setArguments([$config['secret'], $config['previous_secrets']]);
        $container->register(AutosaveLabels::class, AutosaveLabels::class)->setArguments([new Reference('translator', $optional)]);
        $container->register(DoneCookie::class, DoneCookie::class)
            ->setArguments([new Reference('clock'), new Reference(Drafts::class, $optional)])
            ->addTag('kernel.event_listener', ['event' => KernelEvents::RESPONSE]);

        if ($server['enabled']) {
            self::server($container, $config['ttl'], $server);
        }

        $container->register(AutosaveTypeExtension::class, AutosaveTypeExtension::class)
            ->setArguments([
                new Reference(DraftKeys::class),
                new Reference(AutosaveLabels::class),
                new Reference('request_stack'),
                $config['ttl'],
                $config['debounce'],
                $config['max_bytes'],
                $server['enabled'],
                new Reference(DraftOwner::class, $optional),
                new Reference(Drafts::class, $optional),
                new Reference('router', $optional),
                new Reference(DraftRequest::class, $optional),
            ])
            ->addTag('form.type_extension');
    }

    /**
     * @param ServerConfig $server
     */
    private static function server(ContainerBuilder $container, int $seconds, array $server): void
    {
        if ('memory' === $server['store']) {
            $container->register(InMemoryDraftStore::class, InMemoryDraftStore::class)->addTag('kernel.reset', ['method' => 'reset']);
            $container->setAlias(DraftStore::class, InMemoryDraftStore::class)->setPublic(true);
        } else {
            $container->register(DoctrineDraftStore::class, DoctrineDraftStore::class)
                ->setArguments([new Reference('doctrine.dbal.'.$server['connection'].'_connection')]);
            $container->setAlias(DraftStore::class, DoctrineDraftStore::class)->setPublic(true);
            $container->register(BinaryKeysListener::class, BinaryKeysListener::class)->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        }

        if (!$server['encrypt']) {
            $container->register(PlainSealer::class, PlainSealer::class);
            $container->setAlias(DraftSealer::class, PlainSealer::class);
        }

        $container->setParameter(self::KEY, $server['key']);
        $container->setParameter(self::KMS, $server['kms']);

        $container->register(Drafts::class, Drafts::class)
            ->setArguments([
                new Reference(DraftStore::class),
                new Reference(DraftSealer::class),
                new Reference(DraftKeys::class),
                new Reference('clock'),
                $seconds,
                $server['max_bytes'],
            ])
            ->setPublic(true);
        $container->register(DraftRequest::class, DraftRequest::class)
            ->setArguments([new Reference(ServerStorePass::TOKEN_MANAGER)]);
        $container->register(DraftController::class, DraftController::class)
            ->setArguments([
                new Reference(Drafts::class),
                new Reference(DraftRequest::class),
                new Reference(DraftOwner::class),
                $server['max_bytes'],
            ])
            ->addTag('controller.service_arguments')
            ->setPublic(true);
        $container->register(PurgeCommand::class, PurgeCommand::class)
            ->setArguments([new Reference(Drafts::class)])
            ->addTag('console.command');

        if (interface_exists(PersonalDataEraser::class)) {
            $container->register(DraftsPrivacy::class, DraftsPrivacy::class)
                ->setArguments([new Reference(Drafts::class)])
                ->addTag(PhilPrivacyBundle::EXPORTER_TAG)
                ->addTag(PhilPrivacyBundle::ERASER_TAG);
        }
    }
}
