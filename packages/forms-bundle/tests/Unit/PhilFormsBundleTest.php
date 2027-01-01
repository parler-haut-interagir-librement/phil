<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit;

use LogicException;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\AccessLinks\TokenHasher;
use Phil\FormsBundle\Application\AddressRekeying;
use Phil\FormsBundle\Application\Contract\LinkRecords;
use Phil\FormsBundle\Application\Contract\PersonalLinks;
use Phil\FormsBundle\Application\CurrentSubject;
use Phil\FormsBundle\Application\EntryNotifier;
use Phil\FormsBundle\Application\HmacEmailDigester;
use Phil\FormsBundle\Application\Retention;
use Phil\FormsBundle\Application\SealedValues;
use Phil\FormsBundle\Application\SentKeys;
use Phil\FormsBundle\Application\Submissions;
use Phil\FormsBundle\Domain\Contract\AbandonmentCounts;
use Phil\FormsBundle\Domain\Contract\AddressDigests;
use Phil\FormsBundle\Domain\Contract\AttachmentStore;
use Phil\FormsBundle\Domain\Contract\ChoicePlaces;
use Phil\FormsBundle\Domain\Contract\ConditionEvaluator;
use Phil\FormsBundle\Domain\Contract\EntryAttachments;
use Phil\FormsBundle\Domain\Contract\FieldSealer;
use Phil\FormsBundle\Domain\Contract\SentForms;
use Phil\FormsBundle\Domain\Logic\BasicConditions;
use Phil\FormsBundle\Domain\Repository\FormRepository;
use Phil\FormsBundle\Infrastructure\AccessLinks\AccessLinksPersonalLinks;
use Phil\FormsBundle\Infrastructure\AccessLinks\InvitationRecords;
use Phil\FormsBundle\Infrastructure\AccessLinks\LinkSchemaListener;
use Phil\FormsBundle\Infrastructure\Console\PurgeEntriesCommand;
use Phil\FormsBundle\Infrastructure\Console\RekeyAddressesCommand;
use Phil\FormsBundle\Infrastructure\Console\RereadWebhooksCommand;
use Phil\FormsBundle\Infrastructure\DependencyInjection\FieldSealerPass;
use Phil\FormsBundle\Infrastructure\DependencyInjection\FormsServices;
use Phil\FormsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineAbandonmentCounts;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineAttachments;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineFormRepository;
use Phil\FormsBundle\Infrastructure\Form\EntryType;
use Phil\FormsBundle\Infrastructure\Http\AbandonmentController;
use Phil\FormsBundle\Infrastructure\Http\FormController;
use Phil\FormsBundle\Infrastructure\KeyManagement\KeyManagementFieldSealer;
use Phil\FormsBundle\Infrastructure\Mailer\EmailNotifier;
use Phil\FormsBundle\Infrastructure\Privacy\FormEntriesPrivacy;
use Phil\FormsBundle\Infrastructure\Security\TokenCurrentSubject;
use Phil\FormsBundle\Infrastructure\Webhook\WebhookNotifier;
use Phil\FormsBundle\PhilFormsBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\KeyManagement\DataKeyGeneratorInterface;
use Symfony\Component\KeyManagement\Local\SodiumKms;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

#[CoversClass(PhilFormsBundle::class)]
#[CoversClass(FormsServices::class)]
#[CoversClass(FieldSealerPass::class)]
final class PhilFormsBundleTest extends TestCase
{
    public function testTheServices(): void
    {
        $container = $this->load([['sender' => 'site@example.com', 'subject_prefix' => '[Site] ', 'webhook_secret' => 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', 'template' => 'forms/page.html.twig']]);
        $clock = new Reference('clock');
        $repository = new Reference(FormRepository::class);

        self::assertSame('phil_forms', $this->extension()->getAlias());
        self::assertSame(['service_container', DoctrineFormRepository::class, DoctrineAttachments::class, DoctrineAbandonmentCounts::class, BinaryKeysListener::class, BasicConditions::class, HmacEmailDigester::class, SentKeys::class, SealedValues::class, Submissions::class, Retention::class, EntryType::class, FormController::class, AbandonmentController::class, EmailNotifier::class, PhilFormsBundle::WEBHOOK_CLIENT, WebhookNotifier::class, FormEntriesPrivacy::class, PurgeEntriesCommand::class, RereadWebhooksCommand::class, RekeyAddressesCommand::class], array_keys($container->getDefinitions()));
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
        self::assertSame(DoctrineFormRepository::class, (string) $container->getAlias(SentForms::class));
        self::assertSame(['%kernel.secret%', []], $container->getDefinition(HmacEmailDigester::class)->getArguments());
        $digester = new Reference(HmacEmailDigester::class);
        $entityManager = new Reference('doctrine.orm.entity_manager');
        $logger = new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        self::assertEquals([$entityManager, new Reference(DoctrineAttachments::class)], $container->getDefinition(DoctrineFormRepository::class)->getArguments());
        self::assertEquals([$entityManager, new Reference(AttachmentStore::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), $logger], $container->getDefinition(DoctrineAttachments::class)->getArguments());
        self::assertSame([DoctrineAttachments::class, true], [(string) $container->getAlias(EntryAttachments::class), $container->getAlias(EntryAttachments::class)->isPublic()]);
        self::assertEquals([$entityManager], $container->getDefinition(DoctrineAbandonmentCounts::class)->getArguments());
        self::assertSame([DoctrineAbandonmentCounts::class, true], [(string) $container->getAlias(AbandonmentCounts::class), $container->getAlias(AbandonmentCounts::class)->isPublic()]);
        self::assertSame(DoctrineFormRepository::class, (string) $container->getAlias(FormRepository::class));
        self::assertTrue($container->getAlias(FormRepository::class)->isPublic());
        self::assertSame([DoctrineFormRepository::class, true], [(string) $container->getAlias(ChoicePlaces::class), $container->getAlias(ChoicePlaces::class)->isPublic()]);
        self::assertSame([BasicConditions::class, false], [(string) $container->getAlias(ConditionEvaluator::class), $container->getAlias(ConditionEvaluator::class)->isPublic()]);
        $logic = new Reference(ConditionEvaluator::class);
        $sealer = new Reference(FieldSealer::class, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        self::assertEquals([$sealer], $container->getDefinition(SealedValues::class)->getArguments());
        self::assertTrue($container->getDefinition(SealedValues::class)->isPublic());
        self::assertEquals([$repository, $clock, $digester, new TaggedIteratorArgument('phil_forms.notifier'), new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE), $logic, $sealer, new Reference(ChoicePlaces::class), false], $container->getDefinition(Submissions::class)->getArguments());
        self::assertTrue($container->getDefinition(Submissions::class)->isPublic());
        $linkRecords = new Reference(LinkRecords::class, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        self::assertEquals([$repository, $clock, $linkRecords], $container->getDefinition(Retention::class)->getArguments());
        $translator = new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        self::assertTrue($container->getDefinition(EntryType::class)->hasTag('form.type'));
        self::assertEquals([$sealer, false, true, $logic, $clock, $translator], $container->getDefinition(EntryType::class)->getArguments(), 'phil/form-logic installed, the conditions apply in the browser too');
        $controller = $container->getDefinition(FormController::class);
        self::assertEquals([$repository, new Reference(Submissions::class), new Reference('form.factory'), new Reference('twig'), 'forms/page.html.twig', $translator, new Reference(CurrentSubject::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference(PersonalLinks::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), false, new Reference(SentKeys::class), new Reference(SentForms::class)], $controller->getArguments());
        self::assertTrue($controller->hasTag('controller.service_arguments'));
        self::assertTrue($controller->isPublic());
        $abandonment = $container->getDefinition(AbandonmentController::class);
        self::assertEquals([$repository, new Reference(AbandonmentCounts::class), false], $abandonment->getArguments());
        self::assertSame([true, true], [$abandonment->hasTag('controller.service_arguments'), $abandonment->isPublic()]);
        self::assertFalse($container->has(PersonalLinks::class), 'no key, no personal links');
        self::assertFalse($container->has(LinkRecords::class), 'nor anything to export or purge');
        self::assertEquals([new Reference('mailer.transports'), 'site@example.com', '[Site] ', $logic], $container->getDefinition(EmailNotifier::class)->getArguments());
        self::assertTrue($container->getDefinition(EmailNotifier::class)->hasTag('phil_forms.notifier'));
        self::assertEquals([new Reference('phil_forms.webhook_client'), 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', $clock], $container->getDefinition(WebhookNotifier::class)->getArguments());
        self::assertSame(NoPrivateNetworkHttpClient::class, $container->getDefinition(PhilFormsBundle::WEBHOOK_CLIENT)->getClass());
        self::assertEquals([new Reference('http_client')], $container->getDefinition(PhilFormsBundle::WEBHOOK_CLIENT)->getArguments());
        self::assertTrue($container->getDefinition(WebhookNotifier::class)->hasTag('phil_forms.notifier'));
        $privacy = $container->getDefinition(FormEntriesPrivacy::class);
        self::assertEquals([$repository, $digester, new Reference(SealedValues::class), new Reference(EntryAttachments::class), $linkRecords], $privacy->getArguments());
        self::assertSame([true, true], [$privacy->hasTag('phil_privacy.exporter'), $privacy->hasTag('phil_privacy.eraser')]);
        self::assertEquals([new Reference(Retention::class), new Reference(EntryAttachments::class)], $container->getDefinition(PurgeEntriesCommand::class)->getArguments());
        self::assertTrue($container->getDefinition(PurgeEntriesCommand::class)->hasTag('console.command'));
        self::assertEquals([new Reference(FormRepository::class)], $container->getDefinition(RereadWebhooksCommand::class)->getArguments());
        self::assertTrue($container->getDefinition(RereadWebhooksCommand::class)->hasTag('console.command'));
        self::assertEquals([new Definition(AddressRekeying::class, [new Reference(AddressDigests::class), new Reference(HmacEmailDigester::class), new Reference(SealedValues::class)])], $container->getDefinition(RekeyAddressesCommand::class)->getArguments());
        self::assertSame(DoctrineFormRepository::class, (string) $container->getAlias(AddressDigests::class));
        self::assertTrue($container->getDefinition(RekeyAddressesCommand::class)->hasTag('console.command'));
        self::assertTrue($container->getAutoconfiguredInstanceof()[EntryNotifier::class]->hasTag(PhilFormsBundle::NOTIFIER_TAG));
        self::assertSame(['phil_forms.notifier', 'phil_forms.webhook_client'], [PhilFormsBundle::NOTIFIER_TAG, PhilFormsBundle::WEBHOOK_CLIENT]);
        self::assertSame([false, false], [$container->getDefinition(BasicConditions::class)->isPublic(), $container->getDefinition(HmacEmailDigester::class)->isPublic()]);
    }

    public function testThePersonalLinksAndTheAbandonmentsAreConfigured(): void
    {
        $keys = [str_repeat('a', 32), str_repeat('b', 32)];
        $container = $this->load([['abandonment' => true, 'links' => ['keys' => $keys]]]);
        $store = new Reference(FormsServices::LINK_STORE);

        self::assertTrue($container->getDefinition(FormController::class)->getArgument(8));
        self::assertTrue($container->getDefinition(AbandonmentController::class)->getArgument(2));
        self::assertSame([AccessLinksPersonalLinks::class, true], [(string) $container->getAlias(PersonalLinks::class), $container->getAlias(PersonalLinks::class)->isPublic()]);
        $links = $container->getDefinition(AccessLinksPersonalLinks::class);
        self::assertTrue($links->isPublic());
        self::assertEquals([$store, new Definition(TokenHasher::class, $keys), new Reference('router'), new Reference('clock'), new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $links->getArguments());
        self::assertSame(DbalInvitationStore::class, $container->getDefinition(FormsServices::LINK_STORE)->getClass());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(FormsServices::LINK_STORE)->getArguments());
        self::assertSame(InvitationRecords::class, (string) $container->getAlias(LinkRecords::class));
        self::assertEquals([$store, new Reference('clock')], $container->getDefinition(InvitationRecords::class)->getArguments());
        self::assertEquals([$store], $container->getDefinition(LinkSchemaListener::class)->getArguments());
        self::assertSame(['doctrine.event_listener' => [['event' => 'postGenerateSchema']]], $container->getDefinition(LinkSchemaListener::class)->getTags());
    }

    public function testSensitiveValuesAreSealedThroughKeyManagementWhenAMasterKeyIsNamed(): void
    {
        $default = $this->compiled(static function (ContainerBuilder $container): void {
            $container->setParameter(FormsServices::SEALING_KEY, 'k2026');
            $container->setParameter(FormsServices::SEALING_KMS, null);
            $container->register('key_management.local', SodiumKms::class);
            $container->setAlias(DataKeyGeneratorInterface::class, 'key_management.local');
        });
        self::assertSame(KeyManagementFieldSealer::class, (string) $default->getAlias(FieldSealer::class));
        self::assertEquals([new Reference(DataKeyGeneratorInterface::class), 'k2026'], $default->getDefinition(KeyManagementFieldSealer::class)->getArguments());

        $named = $this->compiled(static function (ContainerBuilder $container): void {
            $container->setParameter(FormsServices::SEALING_KEY, 'forms');
            $container->setParameter(FormsServices::SEALING_KMS, 'key_management.vault');
            $container->register('key_management.vault', SodiumKms::class);
        });
        self::assertEquals([new Reference('key_management.vault'), 'forms'], $named->getDefinition(KeyManagementFieldSealer::class)->getArguments());

        $own = $this->compiled(static function (ContainerBuilder $container): void {
            $container->setParameter(FormsServices::SEALING_KEY, 'k2026');
            $container->setParameter(FormsServices::SEALING_KMS, 'key_management.missing');
            $container->register('app.sealer', KeyManagementFieldSealer::class);
            $container->setAlias(FieldSealer::class, 'app.sealer');
        });
        self::assertSame('app.sealer', (string) $own->getAlias(FieldSealer::class));
        self::assertFalse($own->hasDefinition(KeyManagementFieldSealer::class));

        $none = $this->compiled(static function (ContainerBuilder $container): void {
            $container->setParameter(FormsServices::SEALING_KEY, null);
            $container->setParameter(FormsServices::SEALING_KMS, 'key_management.missing');
        });
        self::assertFalse($none->has(FieldSealer::class));

        $unconfigured = $this->compiled(static function (ContainerBuilder $container): void {
        });
        self::assertFalse($unconfigured->has(FieldSealer::class));
        self::assertFalse($unconfigured->hasDefinition(KeyManagementFieldSealer::class));

        $loaded = $this->load([['sealing' => ['key' => 'k2026', 'kms' => 'key_management.vault']]]);
        self::assertSame(['k2026', 'key_management.vault'], [$loaded->getParameter(FormsServices::SEALING_KEY), $loaded->getParameter(FormsServices::SEALING_KMS)]);
        self::assertSame([null, null], [$this->load([])->getParameter(FormsServices::SEALING_KEY), $this->load([])->getParameter(FormsServices::SEALING_KMS)]);
    }

    public function testAMasterKeyWithoutItsClientStopsTheContainer(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(FormsServices::SEALING_KEY, 'k2026');
        $container->setParameter(FormsServices::SEALING_KMS, null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('"phil_forms.sealing.key" seals the values of sensitive fields through the KMS "Symfony\\Component\\KeyManagement\\DataKeyGeneratorInterface", which is not defined: register Symfony\\Component\\KeyManagement\\KeyManagementBundle and configure "key_management.clients", or set "phil_forms.sealing.kms" to the service of a client.');

        new FieldSealerPass()->process($container);
    }

    public function testAMasterKeyWithoutTheComponentStopsTheContainer(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(FormsServices::SEALING_KEY, 'k2026');
        $container->setParameter(FormsServices::SEALING_KMS, null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('"phil_forms.sealing.key" seals the values of sensitive fields through Symfony\'s KeyManagement component, which is not installed: run "composer require symfony/key-management", or remove the option and set "phil_forms.allow_unsealed_sensitive: true" to keep the values as sent.');

        new FieldSealerPass(false)->process($container);
    }

    public function testTheApplicationMayChooseToKeepSensitiveValuesAsSent(): void
    {
        $allowed = $this->load([['allow_unsealed_sensitive' => true]]);

        self::assertTrue($allowed->getDefinition(Submissions::class)->getArgument(8));
        self::assertTrue($allowed->getDefinition(EntryType::class)->getArgument(1));
        self::assertFalse($this->load([])->getDefinition(Submissions::class)->getArgument(8));
        self::assertFalse($this->load([])->getDefinition(EntryType::class)->getArgument(1));
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['allow_unsealed_sensitive' => 'yes']]);
    }

    public function testAnEmptySealingOptionIsRefused(): void
    {
        foreach ([['key' => ''], ['key' => 'k2026', 'kms' => '']] as $sealing) {
            try {
                $this->load([['sealing' => $sealing]]);
                self::fail(json_encode($sealing, \JSON_THROW_ON_ERROR));
            } catch (InvalidConfigurationException $invalidConfigurationException) {
                self::assertStringContainsString('phil_forms.sealing', $invalidConfigurationException->getMessage());
            }
        }
    }

    public function testANullSealingOptionIsTheDefault(): void
    {
        $container = $this->load([['sealing' => ['key' => null, 'kms' => null]]]);

        self::assertFalse($container->hasAlias(FieldSealer::class));
        self::assertFalse($container->hasDefinition(KeyManagementFieldSealer::class));
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertFalse($container->hasDefinition(EmailNotifier::class));
        self::assertFalse($container->hasDefinition(WebhookNotifier::class));
        self::assertSame('@PhilForms/form.html.twig', $container->getDefinition(FormController::class)->getArgument(4));
        self::assertSame('', $this->load([['sender' => 'site@example.com']])->getDefinition(EmailNotifier::class)->getArgument(2));
        self::assertSame(['s3cret', []], $this->load([['digest_key' => 's3cret']])->getDefinition(HmacEmailDigester::class)->getArguments());
        self::assertSame(['s3cret'], $this->load([['digest_key' => 's3cret']])->getDefinition(SentKeys::class)->getArguments());
        $this->expectExceptionMessageIsOrContains('The path "phil_forms.template" cannot contain an empty value, but got "".');

        $this->load([['template' => '']]);
    }

    public function testTheKeysReplacedAreGivenToTheDigester(): void
    {
        $seven = ['a', 'b', 'c', 'd', 'e', 'f', 'g'];
        self::assertSame(['new', $seven], $this->load([['digest_key' => 'new', 'previous_digest_keys' => $seven]])->getDefinition(HmacEmailDigester::class)->getArguments());

        foreach (['At most 7 previous keys are read' => [...$seven, 'h'], 'cannot contain an empty value' => ['']] as $message => $keys) {
            try {
                $this->load([['previous_digest_keys' => $keys]]);
                self::fail($message);
            } catch (InvalidConfigurationException $invalid) {
                self::assertStringContainsString($message, $invalid->getMessage());
            }
        }
    }

    public function testTheSignedInUserIsTheSubjectUnlessTheApplicationNamesAnother(): void
    {
        $withSecurity = $this->compiled(static function (ContainerBuilder $container): void {
            $container->register('security.token_storage', TokenStorage::class);
        });
        self::assertSame(TokenCurrentSubject::class, (string) $withSecurity->getAlias(CurrentSubject::class));
        self::assertEquals([new Reference('security.token_storage')], $withSecurity->getDefinition(TokenCurrentSubject::class)->getArguments());

        $own = $this->compiled(static function (ContainerBuilder $container): void {
            $container->register('security.token_storage', TokenStorage::class);
            $container->register('app.subject', TokenCurrentSubject::class);
            $container->setAlias(CurrentSubject::class, 'app.subject');
        });
        self::assertSame('app.subject', (string) $own->getAlias(CurrentSubject::class));
        self::assertFalse($own->hasDefinition(TokenCurrentSubject::class));

        $ownDefinition = $this->compiled(static function (ContainerBuilder $container): void {
            $container->register('security.token_storage', TokenStorage::class);
            $container->register(CurrentSubject::class, TokenCurrentSubject::class);
        });
        self::assertFalse($ownDefinition->hasAlias(CurrentSubject::class));

        $anonymous = $this->compiled(static function (ContainerBuilder $container): void {
        });
        self::assertFalse($anonymous->hasAlias(CurrentSubject::class));
        self::assertFalse($anonymous->hasDefinition(TokenCurrentSubject::class));
    }

    /**
     * The bundle's compiler passes run over a container the callback prepares, before optimization.
     *
     * @param callable(ContainerBuilder): void $prepare
     */
    private function compiled(callable $prepare): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $prepare($container);
        new PhilFormsBundle()->build($container);

        foreach ($container->getCompilerPassConfig()->getBeforeOptimizationPasses() as $pass) {
            $pass->process($container);
        }

        return $container;
    }

    public function testSpamProtectionIsRequiredAndTheMappingPrepended(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $with = $this->builder('phil_spam_protection', 'doctrine');
        $extension->prepend($with);
        self::assertSame([['orm' => ['mappings' => ['PhilFormsBundle' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => \dirname(__DIR__, 2).'/src/Domain/Model', 'prefix' => 'Phil\FormsBundle\Domain\Model']]]]], $with->getExtensionConfig('doctrine'));

        $withoutDoctrine = $this->builder('phil_spam_protection');
        $extension->prepend($withoutDoctrine);
        self::assertSame([], $withoutDoctrine->getExtensionConfig('doctrine'));
        self::assertSame([[], []], [$withoutDoctrine->getExtensionConfig('framework'), $withoutDoctrine->getExtensionConfig('asset_mapper')]);

        $page = $this->builder('phil_spam_protection', 'framework', 'asset_mapper');
        $extension->prepend($page);
        self::assertSame([['csrf_protection' => ['stateless_token_ids' => ['phil_forms_entry']]]], $page->getExtensionConfig('framework'));
        self::assertSame([['paths' => [PhilFormsBundle::CONTROLLERS_DIR => '@phil/forms-bundle']]], $page->getExtensionConfig('asset_mapper'));
        self::assertFileExists(PhilFormsBundle::CONTROLLERS_DIR.'/abandonment_controller.js');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('PhilFormsBundle protects its forms with PhilSpamProtectionBundle, from phil/spam-protection-bundle: register it too.');
        $extension->prepend($this->builder('doctrine'));
    }

    private function builder(string ...$aliases): ContainerBuilder
    {
        $builder = new ContainerBuilder();

        foreach ($aliases as $alias) {
            $builder->registerExtension(new class($alias) extends Extension {
                public function __construct(
                    private readonly string $alias,
                ) {
                }

                public function load(array $configs, ContainerBuilder $container): void
                {
                }

                public function getAlias(): string
                {
                    return $this->alias;
                }
            });
        }

        return $builder;
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilFormsBundle()->getContainerExtension();
        self::assertNotNull($extension);

        return $extension;
    }
}
