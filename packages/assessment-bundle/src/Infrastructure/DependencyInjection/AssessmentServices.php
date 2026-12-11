<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\DependencyInjection;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Phil\Assessment\Bank\QuestionRepository;
use Phil\AssessmentBundle\Application\Attempts;
use Phil\AssessmentBundle\Application\BankAdministration;
use Phil\AssessmentBundle\Application\Contract\CurrentPerson;
use Phil\AssessmentBundle\Application\Marking;
use Phil\AssessmentBundle\Application\View\AttemptPresenter;
use Phil\AssessmentBundle\Domain\Repository\AssessmentRepository;
use Phil\AssessmentBundle\Domain\Repository\AttemptRepository;
use Phil\AssessmentBundle\Domain\Repository\QuestionBankRepository;
use Phil\AssessmentBundle\Infrastructure\Console\ImportDocumentCommand;
use Phil\AssessmentBundle\Infrastructure\Doctrine\AssessmentSchemaListener;
use Phil\AssessmentBundle\Infrastructure\Doctrine\DbalAssessmentRepository;
use Phil\AssessmentBundle\Infrastructure\Doctrine\DbalAttemptRepository;
use Phil\AssessmentBundle\Infrastructure\Doctrine\DbalQuestionBankRepository;
use Phil\AssessmentBundle\Infrastructure\Http\Access;
use Phil\AssessmentBundle\Infrastructure\Http\AssessmentGuard;
use Phil\AssessmentBundle\Infrastructure\Http\AttemptController;
use Phil\AssessmentBundle\Infrastructure\Http\BankController;
use Phil\AssessmentBundle\Infrastructure\Http\GradingController;
use Phil\AssessmentBundle\Infrastructure\Http\Pages;
use Phil\AssessmentBundle\Infrastructure\Privacy\AssessmentPrivacy;
use Phil\AssessmentBundle\Infrastructure\Security\AssessmentVoter;
use Phil\AssessmentBundle\Infrastructure\Security\TokenCurrentPerson;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The bundle's services: the repositories on the configured connection, the application services, and each
 * integration — the schema listener, the voter, the pages, the command, the privacy requests — only when what it needs
 * is there.
 *
 * @phpstan-type Config array{
 *     connection: string,
 *     grace_seconds: int,
 *     person: ?string,
 *     pages: bool,
 *     layout: string,
 *     roles: array{take: ?string, grader: string, manager: string},
 * }
 */
final class AssessmentServices
{
    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $dbal = new Reference('doctrine.dbal.'.$config['connection'].'_connection');
        $clock = new Reference('clock');

        $container->register(DbalQuestionBankRepository::class, DbalQuestionBankRepository::class)->setArguments([$dbal, $clock]);
        $container->setAlias(QuestionBankRepository::class, DbalQuestionBankRepository::class)->setPublic(true);
        $container->setAlias(QuestionRepository::class, DbalQuestionBankRepository::class);
        $container->register(DbalAssessmentRepository::class, DbalAssessmentRepository::class)->setArguments([$dbal, $clock]);
        $container->setAlias(AssessmentRepository::class, DbalAssessmentRepository::class)->setPublic(true);
        $container->register(DbalAttemptRepository::class, DbalAttemptRepository::class)->setArguments([$dbal]);
        $container->setAlias(AttemptRepository::class, DbalAttemptRepository::class)->setPublic(true);

        if (class_exists(GenerateSchemaEventArgs::class)) {
            $container->register(AssessmentSchemaListener::class, AssessmentSchemaListener::class)
                ->setArguments([$dbal])
                ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }

        $questions = new Reference(QuestionBankRepository::class);
        $attempts = new Reference(AttemptRepository::class);
        $assessments = new Reference(AssessmentRepository::class);

        $container->register(Attempts::class, Attempts::class)->setArguments([$attempts, $assessments, $questions, $clock, $config['grace_seconds']])->setPublic(true);
        $container->register(Marking::class, Marking::class)->setArguments([$attempts, $questions, $clock])->setPublic(true);
        $container->register(BankAdministration::class, BankAdministration::class)->setArguments([$questions, $assessments])->setPublic(true);
        $container->register(AttemptPresenter::class, AttemptPresenter::class)->setArguments([$questions, $clock])->setPublic(true);
        $container->register(AssessmentVoter::class, AssessmentVoter::class)
            ->setArguments([new Reference('security.access.decision_manager'), $config['roles']['take'], $config['roles']['grader'], $config['roles']['manager']])
            ->addTag('security.voter');

        self::integrations($container, $config);
    }

    /**
     * @param Config $config
     */
    private static function integrations(ContainerBuilder $container, array $config): void
    {
        if ($config['pages'] && self::has($container, 'twig', 'TwigBundle')) {
            if (null === $config['person']) {
                $container->register(TokenCurrentPerson::class, TokenCurrentPerson::class)->setArguments([new Reference('security.token_storage')]);
            }

            $container->setAlias(CurrentPerson::class, $config['person'] ?? TokenCurrentPerson::class);
            $container->register(AssessmentGuard::class, AssessmentGuard::class)->setArguments([new Reference(CsrfProtectionPass::TOKEN_MANAGER)]);
            $container->register(Access::class, Access::class)->setArguments([new Reference(CsrfProtectionPass::AUTHORIZATION), new Reference(CurrentPerson::class)]);
            $container->register(Pages::class, Pages::class)->setArguments([new Reference('twig'), $config['layout']]);
            $shared = [new Reference(Access::class), new Reference(AssessmentGuard::class), new Reference(Pages::class), new Reference('router')];
            $container->register(AttemptController::class, AttemptController::class)
                ->setArguments([new Reference(AssessmentRepository::class), new Reference(Attempts::class), new Reference(Marking::class), new Reference(AttemptPresenter::class), ...$shared])
                ->setPublic(true);
            $container->register(GradingController::class, GradingController::class)
                ->setArguments([new Reference(AssessmentRepository::class), new Reference(Attempts::class), new Reference(Marking::class), new Reference(AttemptPresenter::class), ...$shared])
                ->setPublic(true);
            $container->register(BankController::class, BankController::class)
                ->setArguments([new Reference(QuestionBankRepository::class), new Reference(AssessmentRepository::class), new Reference(BankAdministration::class), ...$shared])
                ->setPublic(true);
        }

        if (class_exists(Command::class)) {
            $container->register(ImportDocumentCommand::class, ImportDocumentCommand::class)->setArguments([new Reference(BankAdministration::class)])->addTag('console.command');
        }

        if (interface_exists(PersonalDataEraser::class)) {
            $container->register(AssessmentPrivacy::class, AssessmentPrivacy::class)
                ->setArguments([new Reference(AttemptRepository::class), new Reference(AssessmentRepository::class)])
                ->addTag('phil_privacy.exporter')
                ->addTag('phil_privacy.eraser');
        }
    }

    /**
     * Whether the application has a bundle: its extension, in a container that has them all, else its name among the
     * kernel's bundles, which is all an extension sees of the others while it loads.
     */
    private static function has(ContainerBuilder $container, string $extension, string $bundle): bool
    {
        if ($container->hasExtension($extension)) {
            return true;
        }

        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
