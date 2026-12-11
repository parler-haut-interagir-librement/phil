<?php

declare(strict_types=1);

use Phil\AssessmentBundle\Infrastructure\Http\AttemptController;
use Phil\AssessmentBundle\Infrastructure\Http\BankController;
use Phil\AssessmentBundle\Infrastructure\Http\GradingController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of the assessments, under the prefix the application gives them:
 *
 *     phil_assessment:
 *         resource: '@PhilAssessmentBundle/config/routes.php'
 *         prefix: /assessment
 */
return static function (RoutingConfigurator $routes): void {
    $key = ['assessment' => '[a-z0-9][a-z0-9_.-]{0,63}'];
    $id = ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'];
    $question = ['id' => '[a-z0-9][a-z0-9_.-]{0,63}'];

    $routes->add(BankController::INDEX, '/admin')->controller([BankController::class, 'index'])->methods(['GET']);
    $routes->add(BankController::IMPORT, '/admin/import')->controller([BankController::class, 'import'])->methods(['POST']);
    $routes->add(BankController::CONFIRM, '/admin/import/confirm')->controller([BankController::class, 'confirm'])->methods(['POST']);
    $routes->add(BankController::QUESTION, '/admin/question/{id}')->controller([BankController::class, 'question'])->methods(['GET'])->requirements($question);
    $routes->add(BankController::ASSESSMENT, '/admin/assessment/{id}')->controller([BankController::class, 'assessment'])->methods(['GET'])->requirements($question);
    $routes->add(BankController::ACCOMMODATION, '/admin/assessment/{id}/accommodation')->controller([BankController::class, 'accommodation'])->methods(['POST'])->requirements($question);
    $routes->add(GradingController::ATTEMPT, '/grading/attempt/{id}')->controller([GradingController::class, 'attempt'])->methods(['GET'])->requirements($id);
    $routes->add(GradingController::MARK, '/grading/attempt/{id}')->controller([GradingController::class, 'mark'])->methods(['POST'])->requirements($id);
    $routes->add(GradingController::INDEX, '/grading/{assessment}')->controller([GradingController::class, 'index'])->methods(['GET'])->requirements($key);
    $routes->add(AttemptController::ATTEMPT, '/attempt/{id}')->controller([AttemptController::class, 'attempt'])->methods(['GET'])->requirements($id);
    $routes->add(AttemptController::ANSWER, '/attempt/{id}')->controller([AttemptController::class, 'answer'])->methods(['POST'])->requirements($id);
    $routes->add(AttemptController::RESULT, '/attempt/{id}/result')->controller([AttemptController::class, 'result'])->methods(['GET'])->requirements($id);
    $routes->add(AttemptController::SHOW, '/{assessment}')->controller([AttemptController::class, 'show'])->methods(['GET'])->requirements($key);
    $routes->add(AttemptController::START, '/{assessment}/start')->controller([AttemptController::class, 'start'])->methods(['POST'])->requirements($key);
};
