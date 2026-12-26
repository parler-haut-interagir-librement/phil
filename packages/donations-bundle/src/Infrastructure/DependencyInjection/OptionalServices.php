<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\DependencyInjection;

use LogicException;
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Repository\OfferRepository;
use Phil\CommerceSubscriptionBundle\Domain\Repository\SubscriptionRepository;
use Phil\DonationsBundle\Application\Goals;
use Phil\DonationsBundle\Application\Message\IssueTaxReceipt;
use Phil\DonationsBundle\Application\Message\IssueYearlyTaxReceipt;
use Phil\DonationsBundle\Application\Message\SendThankYou;
use Phil\DonationsBundle\Application\Message\SendTributeNotice;
use Phil\DonationsBundle\Application\Port\DonorDirectory;
use Phil\DonationsBundle\Application\Port\PledgeBilling;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Contract\FundRepository;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Event\DonationReceived;
use Phil\DonationsBundle\Infrastructure\Commerce\PledgeCharges;
use Phil\DonationsBundle\Infrastructure\Console\TaxReceiptsCommand;
use Phil\DonationsBundle\Infrastructure\Mailer\DonationMail;
use Phil\DonationsBundle\Infrastructure\Messenger\DonationFollowUps;
use Phil\DonationsBundle\Infrastructure\Messenger\SendThankYouHandler;
use Phil\DonationsBundle\Infrastructure\Messenger\SendTributeNoticeHandler;
use Phil\DonationsBundle\Infrastructure\Privacy\DonationsPrivacy;
use Phil\DonationsBundle\Infrastructure\Privacy\TributeAddressPurger;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\Charity;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueTaxReceiptHandler;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueYearlyTaxReceiptHandler;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptIssuer;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptRecipients;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\YearlyTaxReceipts;
use Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionBilling;
use Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionCharges;
use Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionEndings;
use Phil\ReceiptEmail\Application\DonationReceipts;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Address;

/**
 * The services that lean on a package the application may not have: the subscriptions, the privacy requests, the mails
 * and the tax receipts.
 */
final class OptionalServices
{
    private const string BUS = 'messenger.default_bus';

    private function __construct()
    {
    }

    /**
     * The months of the pledges charged by phil/commerce-subscription-bundle. Without `$opens`, no new pledge goes to it,
     * and those it bills already are still followed.
     */
    public static function subscriptions(ContainerBuilder $container, string $taxCategory, bool $opens): void
    {
        $container->register(SubscriptionBilling::class, SubscriptionBilling::class)
            ->setArguments([...self::references(OfferRepository::class, SubscriptionRepository::class, Subscriptions::class, FundRepository::class), $taxCategory, $opens]);
        $container->setAlias(PledgeBilling::class, SubscriptionBilling::class);
        $container->register(SubscriptionCharges::class, SubscriptionCharges::class)
            ->setArguments(self::references(SubscriptionRepository::class, PledgeRepository::class));
        $container->setAlias(PledgeCharges::class, SubscriptionCharges::class);
        $container->register(SubscriptionEndings::class, SubscriptionEndings::class)
            ->setArguments(self::references(PledgeRepository::class))
            ->addTag('kernel.event_listener', ['event' => SubscriptionEnded::class, 'method' => '__invoke']);
    }

    public static function privacy(ContainerBuilder $container): void
    {
        $container->register(DonationsPrivacy::class, DonationsPrivacy::class)
            ->setArguments([
                ...self::references(DonationRepository::class, PledgeRepository::class, 'clock'),
                self::optional(PledgeBilling::class),
                self::optional('doctrine.orm.entity_manager'),
            ])
            ->addTag('phil_privacy.exporter')
            ->addTag('phil_privacy.eraser');
        $container->register(TributeAddressPurger::class, TributeAddressPurger::class)
            ->setArguments(self::references(DonationRepository::class))
            ->addTag('phil_privacy.retention_purger');
    }

    /**
     * What follows a gift, each part when what it needs is there; the tax receipts, asked for by name, refuse to go
     * without.
     *
     * @param array{from: ?string, thank_you: bool, tribute_notice: bool}                                                                                                                                                                    $emails
     * @param array{enabled: bool, period: 'gift'|'year', funds: list<string>, attach_pdf: bool, charity?: array{name: string, address: list<string>, registration_number: string, issued_in: string, signatory: string, time_zone: string}} $receipts
     */
    public static function followUps(ContainerBuilder $container, ?string $donors, array $emails, array $receipts): void
    {
        if (null !== $donors) {
            $container->setAlias(DonorDirectory::class, $donors);
        }

        $messenger = interface_exists(MessageBusInterface::class);

        if ($receipts['enabled'] && \in_array(false, [null !== $donors, $messenger, class_exists(DonationReceipts::class)], true)) {
            throw new LogicException('The tax receipts of phil_donations need phil/receipt-email, symfony/messenger and "phil_donations.donors", the service that knows the donors.');
        }

        if (!$messenger) {
            return;
        }

        if (interface_exists(MailerInterface::class)) {
            self::mails($container, null !== $donors && $emails['thank_you'], $emails['tribute_notice'], $emails['from']);
        }

        if ($receipts['enabled'] && isset($receipts['charity'])) {
            self::taxReceipts($container, $receipts['charity'], $receipts['funds'], $receipts['attach_pdf'], 'year' === $receipts['period']);
        }

        $container->register(DonationFollowUps::class, DonationFollowUps::class)
            ->setArguments([
                ...self::references(self::BUS, DonationRepository::class),
                $container->hasDefinition(SendThankYouHandler::class),
                $container->hasDefinition(SendTributeNoticeHandler::class),
                $container->hasDefinition(IssueTaxReceiptHandler::class) && 'gift' === $receipts['period'],
                self::optional('logger'),
            ])
            ->addTag('kernel.event_listener', ['event' => DonationReceived::class, 'method' => '__invoke']);
    }

    private static function mails(ContainerBuilder $container, bool $thankYou, bool $tributeNotice, ?string $from): void
    {
        $container->register(DonationMail::class, DonationMail::class)->setArguments([
            self::optional('translator'),
            null === $from ? null : new Definition(Address::class, [$from])->setFactory([Address::class, 'create']),
            '%kernel.default_locale%',
        ]);

        if ($thankYou) {
            $container->register(SendThankYouHandler::class, SendThankYouHandler::class)
                ->setArguments(self::references(DonationRepository::class, FundRepository::class, DonorDirectory::class, Goals::class, DonationMail::class, 'mailer.mailer', 'clock'))
                ->addTag('messenger.message_handler', ['handles' => SendThankYou::class]);
        }

        if ($tributeNotice) {
            $container->register(SendTributeNoticeHandler::class, SendTributeNoticeHandler::class)
                ->setArguments([...self::references(DonationRepository::class, FundRepository::class, DonationMail::class, 'mailer.mailer'), self::optional(DonorDirectory::class)])
                ->addTag('messenger.message_handler', ['handles' => SendTributeNotice::class]);
        }
    }

    /**
     * @param array{name: string, address: list<string>, registration_number: string, issued_in: string, signatory: string, time_zone: string} $charity
     * @param list<string>                                                                                                                     $funds
     */
    private static function taxReceipts(ContainerBuilder $container, array $charity, array $funds, bool $attachPdf, bool $yearly): void
    {
        $container->register(Charity::class, Charity::class)
            ->setArguments([$charity['name'], $charity['address'], $charity['registration_number'], $charity['issued_in'], $charity['signatory'], $charity['time_zone']]);
        $container->register(TaxReceiptIssuer::class, TaxReceiptIssuer::class)
            ->setArguments([...self::references(DonorDirectory::class, DonationReceipts::class, Charity::class, 'clock'), $funds]);
        // Registered with yearly receipts too: messages sent before the setting changed may still wait.
        $container->register(IssueTaxReceiptHandler::class, IssueTaxReceiptHandler::class)
            ->setArguments([...self::references(DonationRepository::class, TaxReceiptIssuer::class, self::BUS), $attachPdf])
            ->addTag('messenger.message_handler', ['handles' => IssueTaxReceipt::class]);
        $container->register(TaxReceiptRecipients::class, TaxReceiptRecipients::class)
            ->setArguments([...self::references(DonationRepository::class, DonorDirectory::class), '%kernel.default_locale%']);

        if (!$yearly) {
            return;
        }

        $container->register(IssueYearlyTaxReceiptHandler::class, IssueYearlyTaxReceiptHandler::class)
            ->setArguments([...self::references(DonationRepository::class, TaxReceiptIssuer::class, self::BUS), $attachPdf])
            ->addTag('messenger.message_handler', ['handles' => IssueYearlyTaxReceipt::class]);
        $container->register(YearlyTaxReceipts::class, YearlyTaxReceipts::class)
            ->setArguments(self::references(DonationRepository::class, TaxReceiptIssuer::class, Charity::class, self::BUS, 'clock'));

        if (class_exists(Command::class)) {
            $container->register(TaxReceiptsCommand::class, TaxReceiptsCommand::class)
                ->setArguments(self::references(YearlyTaxReceipts::class))
                ->addTag('console.command');
        }
    }

    /**
     * @return array<array-key, Reference>
     */
    private static function references(string ...$ids): array
    {
        return array_map(static fn (string $id): Reference => new Reference($id), $ids);
    }

    private static function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }
}
