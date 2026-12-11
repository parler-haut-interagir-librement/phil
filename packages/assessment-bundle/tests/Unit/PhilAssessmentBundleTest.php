<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Unit;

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
use Phil\AssessmentBundle\Infrastructure\DependencyInjection\AssessmentServices;
use Phil\AssessmentBundle\Infrastructure\DependencyInjection\CsrfProtectionPass;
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
use Phil\AssessmentBundle\PhilAssessmentBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilAssessmentBundle::class)]
#[CoversClass(AssessmentServices::class)]
#[CoversClass(CsrfProtectionPass::class)]
final class PhilAssessmentBundleTest extends TestCase
{
    public function testTheDefaultsRegisterTheServicesWithoutThePages(): void
    {
        $container = $this->load([]);

        self::assertSame('phil_assessment', $this->extension()->getAlias());
        self::assertEquals(new Reference('doctrine.dbal.default_connection'), $container->getDefinition(DbalAttemptRepository::class)->getArgument(0));
        self::assertSame(10, $container->getDefinition(Attempts::class)->getArgument(4));
        self::assertTrue($container->getDefinition(Attempts::class)->isPublic());
        self::assertSame(DbalQuestionBankRepository::class, (string) $container->getAlias(QuestionRepository::class));
        self::assertTrue($container->getAlias(QuestionBankRepository::class)->isPublic());
        self::assertSame([null, 'ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER'], \array_slice($container->getDefinition(AssessmentVoter::class)->getArguments(), 1));
        self::assertTrue($container->getDefinition(AssessmentVoter::class)->hasTag('security.voter'));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(AssessmentSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertTrue($container->getDefinition(ImportDocumentCommand::class)->hasTag('console.command'));
        self::assertTrue($container->getDefinition(AssessmentPrivacy::class)->hasTag('phil_privacy.exporter'));
        self::assertTrue($container->getDefinition(AssessmentPrivacy::class)->hasTag('phil_privacy.eraser'));
        self::assertFalse($container->hasDefinition(AttemptController::class));
        self::assertFalse($container->hasDefinition(AssessmentGuard::class));
    }

    public function testTheConfigurationNamesTheConnectionTheRolesAndTheGrace(): void
    {
        $container = $this->load([['connection' => 'lms', 'grace_seconds' => 0, 'roles' => ['take' => 'ROLE_LEARNER', 'grader' => 'ROLE_TEACHER', 'manager' => 'ROLE_ADMIN']]]);

        self::assertEquals(new Reference('doctrine.dbal.lms_connection'), $container->getDefinition(DbalAttemptRepository::class)->getArgument(0));
        self::assertSame(0, $container->getDefinition(Attempts::class)->getArgument(4));
        self::assertSame(['ROLE_LEARNER', 'ROLE_TEACHER', 'ROLE_ADMIN'], \array_slice($container->getDefinition(AssessmentVoter::class)->getArguments(), 1));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'lms']], $container->getDefinition(AssessmentSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testEveryServiceGetsItsArgumentsAndItsVisibility(): void
    {
        $container = $this->load([['roles' => ['take' => 'ROLE_LEARNER']]], ['TwigBundle' => TwigBundle::class]);
        $dbal = new Reference('doctrine.dbal.default_connection');
        $clock = new Reference('clock');
        $questions = new Reference(QuestionBankRepository::class);
        $attempts = new Reference(AttemptRepository::class);
        $assessments = new Reference(AssessmentRepository::class);
        $shared = [new Reference(Access::class), new Reference(AssessmentGuard::class), new Reference(Pages::class), new Reference('router')];
        $expected = [
            DbalQuestionBankRepository::class => [[$dbal, $clock], false],
            DbalAssessmentRepository::class => [[$dbal, $clock], false],
            DbalAttemptRepository::class => [[$dbal], false],
            AssessmentSchemaListener::class => [[$dbal], false],
            Attempts::class => [[$attempts, $assessments, $questions, $clock, 10], true],
            Marking::class => [[$attempts, $questions, $clock], true],
            BankAdministration::class => [[$questions, $assessments], true],
            AttemptPresenter::class => [[$questions, $clock], true],
            AssessmentVoter::class => [[new Reference('security.access.decision_manager'), 'ROLE_LEARNER', 'ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER'], false],
            TokenCurrentPerson::class => [[new Reference('security.token_storage')], false],
            AssessmentGuard::class => [[new Reference(CsrfProtectionPass::TOKEN_MANAGER)], false],
            Access::class => [[new Reference(CsrfProtectionPass::AUTHORIZATION), new Reference(CurrentPerson::class)], false],
            Pages::class => [[new Reference('twig'), '@PhilAssessment/layout.html.twig'], false],
            AttemptController::class => [[$assessments, new Reference(Attempts::class), new Reference(Marking::class), new Reference(AttemptPresenter::class), ...$shared], true],
            GradingController::class => [[$assessments, new Reference(Attempts::class), new Reference(Marking::class), new Reference(AttemptPresenter::class), ...$shared], true],
            BankController::class => [[$questions, $assessments, new Reference(BankAdministration::class), ...$shared], true],
            ImportDocumentCommand::class => [[new Reference(BankAdministration::class)], false],
            AssessmentPrivacy::class => [[$attempts, $assessments], false],
        ];

        foreach ($expected as $id => [$arguments, $public]) {
            self::assertEquals($arguments, $container->getDefinition($id)->getArguments(), $id);
            self::assertSame($public, $container->getDefinition($id)->isPublic(), $id);
        }

        foreach ([QuestionBankRepository::class => true, AssessmentRepository::class => true, AttemptRepository::class => true, QuestionRepository::class => false] as $alias => $public) {
            self::assertSame($public, $container->getAlias($alias)->isPublic(), $alias);
        }

        self::assertSame(DbalAssessmentRepository::class, (string) $container->getAlias(AssessmentRepository::class));
        self::assertSame(DbalAttemptRepository::class, (string) $container->getAlias(AttemptRepository::class));
    }

    public function testTheGraceRunsFromZeroToTwoMinutes(): void
    {
        self::assertSame(0, $this->load([['grace_seconds' => 0]])->getDefinition(Attempts::class)->getArgument(4));
        self::assertSame(120, $this->load([['grace_seconds' => 120]])->getDefinition(Attempts::class)->getArgument(4));

        $this->expectException(InvalidConfigurationException::class);
        $this->load([['grace_seconds' => -1]]);
    }

    public function testTheLayoutIsNeverEmpty(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['layout' => '']]);
    }

    public function testTheGraceIsBounded(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['grace_seconds' => 121]]);
    }

    public function testThePagesComeWithTwig(): void
    {
        $container = $this->load([], ['TwigBundle' => TwigBundle::class]);

        self::assertTrue($container->hasDefinition(AttemptController::class));
        self::assertTrue($container->getDefinition(AttemptController::class)->isPublic());
        self::assertSame(TokenCurrentPerson::class, (string) $container->getAlias(CurrentPerson::class));
        self::assertEquals(new Reference('security.token_storage'), $container->getDefinition(TokenCurrentPerson::class)->getArgument(0));

        self::assertEquals([new Reference('twig'), '@PhilAssessment/layout.html.twig'], $container->getDefinition(Pages::class)->getArguments());
        self::assertEquals(new Reference(Pages::class), $container->getDefinition(AttemptController::class)->getArgument(6));

        $named = $this->load([['person' => 'app.person', 'layout' => 'assessment/layout.html.twig']], ['TwigBundle' => TwigBundle::class]);
        self::assertSame('app.person', (string) $named->getAlias(CurrentPerson::class));
        self::assertFalse($named->hasDefinition(TokenCurrentPerson::class));
        self::assertSame('assessment/layout.html.twig', $named->getDefinition(Pages::class)->getArgument(1));

        self::assertFalse($this->load([['pages' => false]], ['TwigBundle' => TwigBundle::class])->hasDefinition(AttemptController::class));
    }

    public function testThePagesNeedCsrfProtectionAndSecurity(): void
    {
        $container = $this->load([], ['TwigBundle' => TwigBundle::class]);
        $pass = new CsrfProtectionPass();

        try {
            $pass->process($container);
            self::fail('The CSRF protection is required.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString('"framework.csrf_protection" is false', $logicException->getMessage());
        }

        $container->register(CsrfProtectionPass::TOKEN_MANAGER);

        try {
            $pass->process($container);
            self::fail('Security is required.');
        } catch (LogicException $logicException) {
            self::assertStringContainsString('install symfony/security-bundle', $logicException->getMessage());
        }

        $container->register(CsrfProtectionPass::AUTHORIZATION);
        $pass->process($container);
        $pass->process($this->load([]));

        $bundle = new ContainerBuilder();
        new PhilAssessmentBundle()->build($bundle);
        self::assertCount(1, array_filter($bundle->getCompilerPassConfig()->getPasses(), static fn (CompilerPassInterface $registered): bool => $registered instanceof CsrfProtectionPass));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>      $bundles
     */
    private function load(array $configs, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilAssessmentBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
