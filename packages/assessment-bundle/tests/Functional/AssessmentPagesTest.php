<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Tests\Functional;

use Override;
use Phil\AssessmentBundle\Application\View\AttemptPresenter;
use Phil\AssessmentBundle\Infrastructure\DependencyInjection\AssessmentServices;
use Phil\AssessmentBundle\Infrastructure\Doctrine\AssessmentSchemaListener;
use Phil\AssessmentBundle\Infrastructure\Http\Access;
use Phil\AssessmentBundle\Infrastructure\Http\AssessmentGuard;
use Phil\AssessmentBundle\Infrastructure\Http\AttemptController;
use Phil\AssessmentBundle\Infrastructure\Http\BankController;
use Phil\AssessmentBundle\Infrastructure\Http\GradingController;
use Phil\AssessmentBundle\Infrastructure\Http\Pages;
use Phil\AssessmentBundle\Infrastructure\Security\AssessmentVoter;
use Phil\AssessmentBundle\Infrastructure\Security\TokenCurrentPerson;
use Phil\AssessmentBundle\Tests\Fixtures\Documents;
use Phil\AssessmentBundle\Tests\Functional\App\TestKernel;
use Phil\DevTools\Testing\QueryBudget;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle in an application: its tables from the ORM's schema, its templates, its voters, and its forms posted as
 * a browser without JavaScript posts them.
 */
#[CoversClass(AttemptController::class)]
#[CoversClass(GradingController::class)]
#[CoversClass(BankController::class)]
#[CoversClass(AssessmentGuard::class)]
#[CoversClass(Access::class)]
#[CoversClass(AssessmentVoter::class)]
#[CoversClass(TokenCurrentPerson::class)]
#[CoversClass(AssessmentSchemaListener::class)]
#[CoversClass(AssessmentServices::class)]
#[CoversClass(AttemptPresenter::class)]
#[CoversClass(Pages::class)]
final class AssessmentPagesTest extends WebTestCase
{
    use QueryBudget;

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->kernel()->resetDatabase();
        $this->kernel()->clock()->modify('2026-11-24 10:00:00 UTC');
    }

    public function testTheSchemaOfTheOrmHoldsTheTables(): void
    {
        self::assertTrue($this->kernel()->connection()->createSchemaManager()->tablesExist(['phil_assessment_questions', 'phil_assessment_stimuli', 'phil_assessment_assessments', 'phil_assessment_accommodations', 'phil_assessment_attempts']));
    }

    public function testOnlyAManagerImportsADocument(): void
    {
        $this->client->loginUser(new InMemoryUser('ada', 'x', ['ROLE_USER']));
        $this->client->request('GET', '/assessment/admin');
        self::assertResponseStatusCodeSame(403);

        $this->importDocument();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('section', 'Question capital: version 1');
        self::assertSelectorTextContains('section', 'Assessment quiz: saved');

        $this->importDocument(Documents::json('Which city is the capital of France today?'));
        self::assertSelectorTextContains('section', 'Question capital: version 2');
        self::assertSelectorTextContains('section', 'Question author: version 1');

        $crawler = $this->client->request('GET', '/assessment/admin');
        self::assertResponseIsSuccessful();
        self::assertCount(9, $crawler->filter('tbody tr'));

        $this->client->request('GET', '/assessment/admin/question/capital');
        self::assertSelectorCount(2, 'article');
        self::assertSelectorTextContains('article', 'Version 2');
        self::assertSelectorNotExists('article [role=status]');
    }

    public function testTheAuthorIsToldThePoolFallsShortOfTheDraw(): void
    {
        $this->importDocument(json_encode([
            'format' => 'phil-assessment/1',
            'questions' => [['id' => 'city', 'type' => 'single_choice', 'stem' => 'Which city is the capital of Québec?', 'choices' => [['id' => 'quebec', 'text' => 'Québec'], ['id' => 'laval', 'text' => 'Laval']], 'correct' => ['quebec'], 'draw' => 4]],
        ], \JSON_THROW_ON_ERROR));
        $this->client->request('GET', '/assessment/admin/question/city');

        self::assertSelectorTextSame('article [role=status]', '2 choices available of the 4 asked: each attempt shows them all.');
    }

    public function testABrokenDocumentSaysItsFault(): void
    {
        $this->client->loginUser(new InMemoryUser('grace', 'x', ['ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER']));
        $crawler = $this->client->request('GET', '/assessment/admin');
        $this->client->submit($crawler->filter('form')->form(['document' => '{"format":"qti"}']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'document.format: is not phil-assessment/1');
    }

    public function testTheAttemptPageNeverHoldsTheExpectedAnswers(): void
    {
        $this->importDocument();
        $crawler = $this->start('ada', 'quiz');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertSame('General knowledge', $crawler->filter('h1')->text());
        self::assertCount(9, $crawler->filter('fieldset.phil-assessment__question'));
        self::assertStringNotContainsString('Victor Hugo', $html);
        self::assertStringNotContainsString('3.14159', $html);
        self::assertStringNotContainsString('azurine', $html);
        self::assertStringNotContainsString('Rayleigh', $html);
        self::assertStringNotContainsString('987', $this->withoutRandomValues($crawler, $html));
        self::assertStringNotContainsString('"correct"', $html);
        self::assertSame('The solar system', $crawler->filter('aside h2')->text());
        self::assertCount(1, $crawler->filter('aside'));
        self::assertSame('10:00', $crawler->filter('time')->text());
        self::assertSame('600', $crawler->filter('form')->attr('data-phil--assessment-bundle--timer-seconds-value'));
        self::assertStringContainsString('"10":"10 minutes left."', (string) $crawler->filter('form')->attr('data-phil--assessment-bundle--timer-messages-value'));
        self::assertSame('status', $crawler->filter('[data-phil--assessment-bundle--timer-target=announcer]')->attr('role'));
        self::assertCount(0, $crawler->filter('[aria-live]'));
        self::assertNotSame(['mercury', 'venus', 'earth'], $crawler->filter('#phil-assessment-q3-1 option')->each(static fn (Crawler $option): string => $option->attr('value') ?? '')[1] ?? null);
    }

    public function testADeferredAttemptIsSavedSentAndMarked(): void
    {
        $this->importDocument();
        $crawler = $this->start('ada', 'quiz');
        $form = $crawler->selectButton('Save my answers')->form();
        $form['answers[0]'] = 'paris';
        $form['answers[1]'] = 'victor hugo';
        $form['answers[2]'] = '3,14';
        $this->client->submit($form);

        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        self::assertSame('victor hugo', $crawler->filter('#phil-assessment-q1-control')->attr('value'));
        self::assertCount(0, $crawler->filter('.phil-assessment__feedback'));

        $form = $crawler->selectButton('Send the attempt')->form();
        $form['answers[8]'] = 'Light scatters.';
        $this->client->submit($form);
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();

        self::assertStringContainsString('/result', $this->client->getRequest()->getUri());
        self::assertSame('Total: 3 out of 9.', $crawler->filter('.phil-assessment__total')->text());
        self::assertSelectorTextContains('[data-slot="alert"]', 'Some answers wait for a mark by hand');
        self::assertStringContainsString('Victor Hugo', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('Paris has been the capital since 987.', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString('Sent', $crawler->filter('.isBadge')->text());
    }

    /**
     * A field emptied and checkboxes all unchecked, for which a browser sends nothing, take their answers away; a page
     * that did not have a question leaves its answer.
     */
    public function testAnAnswerClearedOnThePageIsNotTheOneSent(): void
    {
        $this->importDocument();
        $crawler = $this->start('ada', 'quiz');
        $form = $crawler->selectButton('Save my answers')->form();
        $values = $form->getPhpValues();
        $values['action'] = 'save';
        $values['answers'] = [1 => 'victor hugo', 2 => '3.14', 7 => ['a', 'c']];
        $this->client->request('POST', $form->getUri(), $values);
        $crawler = $this->client->followRedirect();
        self::assertCount(2, $crawler->filter('#phil-assessment-q7 input[checked]'));

        $values['answers'] = [1 => ''];
        $values['shown'] = ['1', '7', 'x', ['2']];
        $this->client->request('POST', $form->getUri(), $values);
        $crawler = $this->client->followRedirect();

        self::assertSame('', $crawler->filter('#phil-assessment-q1-control')->attr('value'));
        self::assertCount(0, $crawler->filter('#phil-assessment-q7 input[checked]'));
        self::assertSame('3.14', $crawler->filter('#phil-assessment-q2-control')->attr('value'));
        self::assertSame(array_map(strval(...), range(0, 8)), $crawler->filter('fieldset input[name="shown[]"]')->each(static fn (Crawler $input): string => (string) $input->attr('value')));
    }

    public function testAnAnswerTheQuestionCannotReadIsSaidBesideIt(): void
    {
        $this->importDocument();
        $crawler = $this->start('ada', 'quiz');
        $form = $crawler->selectButton('Save my answers')->form();
        $form['answers[2]'] = 'pi';
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#phil-assessment-q2 [role=alert]', 'This is not a number.');
        self::assertSame('true', $crawler->filter('#phil-assessment-q2')->attr('aria-invalid'));
    }

    public function testAnInteractiveTryGivesItsFeedbackAndTheSolutionOnceFinal(): void
    {
        $this->importDocument();
        $crawler = $this->start('ada', 'drill');
        $form = $crawler->selectButton('Check this answer')->form();
        $form['answers[0]'] = 'lyon';
        $this->client->submit($form);
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();

        self::assertSelectorTextContains('.phil-assessment__feedback', 'Not right.');
        self::assertSelectorTextContains('#phil-assessment-q0', 'one try left');
        self::assertCount(0, $crawler->filter('.phil-assessment__solution'));

        $form = $crawler->selectButton('Check this answer')->form();
        $form['answers[0]'] = 'lyon';
        $this->client->submit($form);
        $crawler = $this->client->followRedirect();

        self::assertSelectorTextContains('.phil-assessment__solution', 'Paris');
        self::assertNotNull($crawler->filter('#phil-assessment-q0')->attr('disabled'));
        self::assertNull($crawler->filter('#phil-assessment-q1')->attr('disabled'));

        $this->client->submit($crawler->selectButton('Send the attempt')->form());
        $crawler = $this->client->followRedirect();
        self::assertSame('Total: 0 out of 4.', $crawler->filter('.phil-assessment__total')->text());
    }

    public function testAFormWithoutItsTokenIsRefused(): void
    {
        $this->importDocument();
        $crawler = $this->start('ada', 'quiz');
        $form = $crawler->selectButton('Save my answers')->form();
        $form['_token'] = 'forged';
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('[role=alert]', 'This form has expired.');
    }

    public function testAnotherPersonNeitherSeesNorAnswersTheAttempt(): void
    {
        $this->importDocument();
        $this->start('ada', 'quiz');
        $uri = $this->client->getRequest()->getUri();

        $this->client->loginUser(new InMemoryUser('bob', 'x', ['ROLE_USER']));
        $this->client->request('GET', $uri);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $uri, ['action' => 'submit']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', $uri.'/result');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/assessment/attempt/00000000-0000-7000-8000-000000000000');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheServerClosesTheAttemptAtItsDeadline(): void
    {
        $this->importDocument();
        $crawler = $this->start('ada', 'quiz');
        $uri = $this->client->getRequest()->getUri();
        $form = $crawler->selectButton('Save my answers')->form();
        $form['answers[0]'] = 'paris';

        $this->kernel()->clock()->modify('+604 seconds');
        $this->client->submit($form);
        self::assertResponseRedirects();

        $this->kernel()->clock()->modify('+2 seconds');
        $this->client->request('GET', $uri);
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();

        self::assertStringContainsString('Time ran out', $crawler->filter('.isBadge')->text());
        self::assertSame('Total: 1 out of 9.', $crawler->filter('.phil-assessment__total')->text());
    }

    public function testAMarkerMarksAnEssay(): void
    {
        $this->importDocument();
        $crawler = $this->start('ada', 'quiz');
        $form = $crawler->selectButton('Send the attempt')->form();
        $form['answers[8]'] = 'Light scatters.';
        $this->client->submit($form);
        $attempt = (string) preg_replace('#.*/attempt/([0-9a-f-]{36})/result$#', '$1', (string) $this->client->getResponse()->headers->get('Location'));

        $this->client->request('GET', '/assessment/grading/attempt/'.$attempt);
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser(new InMemoryUser('grace', 'x', ['ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER']));
        $this->client->request('GET', '/assessment/grading/quiz');
        self::assertSelectorTextContains('tbody', 'ada');
        self::assertSelectorTextContains('tbody', 'To mark');

        $crawler = $this->client->request('GET', '/assessment/grading/attempt/'.$attempt);
        self::assertSelectorTextContains('section', 'Expect Rayleigh scattering.');
        $form = $crawler->selectButton('Save the mark')->form(['mark' => '2']);
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role=alert]', 'The mark is a number from 0 to the points of the question.');

        $form = $crawler->selectButton('Save the mark')->form(['mark' => '0,5', 'comment' => 'Short.']);
        $this->client->submit($form);
        self::assertResponseRedirects();

        $crawler = $this->client->request('GET', '/assessment/attempt/'.$attempt.'/result');
        self::assertSame('Total: 0.5 out of 9.', $crawler->filter('.phil-assessment__total')->text());

        $this->client->loginUser(new InMemoryUser('ada', 'x', ['ROLE_USER']));
        $this->client->request('GET', '/assessment/attempt/'.$attempt.'/result');
        self::assertSelectorTextContains('section', 'Marked by hand: 0.5 out of 1.');
        self::assertStringNotContainsString('Rayleigh', (string) $this->client->getResponse()->getContent());
    }

    public function testTheGradingListReadsEachQuestionOnceHoweverManyAttempts(): void
    {
        $this->importDocument();

        foreach (['ada', 'ada', 'bob', 'bob'] as $person) {
            $this->client->submit($this->start($person, 'quiz')->selectButton('Send the attempt')->form());
        }

        $this->client->loginUser(new InMemoryUser('grace', 'x', ['ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER']));

        // The assessment, its attempts, and the nine questions they showed.
        $crawler = $this->assertQueryBudget(11, fn (): Crawler => $this->client->request('GET', '/assessment/grading/quiz'));

        self::assertCount(4, $crawler->filter('tbody')->first()->filter('tr'));
    }

    public function testTheAttemptsAllowedAreKept(): void
    {
        $this->importDocument();

        for ($attempt = 1; $attempt <= 2; ++$attempt) {
            $crawler = $this->start('ada', 'quiz');
            $this->client->submit($crawler->selectButton('Send the attempt')->form());
        }

        $crawler = $this->client->request('GET', '/assessment/quiz');
        self::assertSelectorTextContains('section', 'No attempt left.');
        self::assertCount(0, $crawler->filter('form'));
        self::assertCount(2, $crawler->filter('.phil-assessment__attempts li'));
    }

    public function testAnAccommodationExtendsTheDeadline(): void
    {
        $this->importDocument();
        $crawler = $this->client->request('GET', '/assessment/admin/assessment/quiz');
        $this->client->submit($crawler->selectButton('Save the accommodation')->form(['person' => 'ada', 'extra_minutes' => '5', 'extra_tries' => '1']));
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('section', 'ada: 5 extra minutes, 1 extra tries');

        $this->client->submit($crawler->selectButton('Save the accommodation')->form(['person' => 'bob', 'extra_minutes' => '5000']));
        self::assertResponseStatusCodeSame(422);

        $crawler = $this->start('ada', 'quiz');
        self::assertSame('15:00', $crawler->filter('time')->text());
    }

    public function testACsvFileIsPreviewedThenImported(): void
    {
        $this->client->loginUser(new InMemoryUser('grace', 'x', ['ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER']));
        $crawler = $this->client->request('GET', '/assessment/admin');
        $csv = "question_id,type,stem,choices,correct\ncapital,single_choice,Capital?,Paris|Lyon,1\nbroken,single_choice,Two?,A|B,1|2\n";
        $path = tempnam(sys_get_temp_dir(), 'phil-assessment');
        \assert(\is_string($path));
        file_put_contents($path, $csv);
        $form = $crawler->filter('form')->form();
        $file = $form['file'];
        self::assertInstanceOf(FileFormField::class, $file);
        $file->upload($path);
        $crawler = $this->client->submit($form);
        unlink($path);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('section', '1 new questions, 0 new versions, 1 rows refused.');
        self::assertSelectorTextContains('section', 'Line 3');

        $this->client->submit($crawler->selectButton('Import the file as previewed')->form());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('section', '1 created, 0 updated, 1 refused.');
        self::assertSelectorTextContains('textarea', '3,correct: is refused — A single choice has exactly one right choice.,broken');

        $crawler = $this->client->request('GET', '/assessment/admin');
        self::assertSelectorTextContains('tbody', 'capital');
        self::assertCount(1, $crawler->filter('tbody tr'));
    }

    public function testACsvFileLargerThanOneMebibyteIsRefusedBeforeItIsRead(): void
    {
        $this->client->loginUser(new InMemoryUser('grace', 'x', ['ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER']));
        $crawler = $this->client->request('GET', '/assessment/admin');
        $path = tempnam(sys_get_temp_dir(), 'phil-assessment');
        \assert(\is_string($path));
        file_put_contents($path, "question_id,type,stem,correct\nq,true_false,Yes?,true\n".str_repeat(' ', 1024 * 1024));
        $form = $crawler->filter('form')->form();
        $file = $form['file'];
        self::assertInstanceOf(FileFormField::class, $file);
        $file->upload($path);
        $this->client->submit($form);
        unlink($path);

        self::assertResponseStatusCodeSame(413);
        self::assertSelectorTextContains('[role=alert]', 'This file is larger than 1 MiB: split it into smaller files, then import each one.');

        $this->client->request('POST', '/assessment/admin/import/confirm', ['_token' => $this->token($crawler), 'csv' => str_repeat(' ', 1024 * 1024 + 1), 'fingerprint' => 'any']);
        self::assertResponseStatusCodeSame(413);
        self::assertSelectorTextContains('[role=alert]', 'This file is larger than 1 MiB');
    }

    public function testAFileTheServerCutIsRefusedForItsSizeOrAsIncomplete(): void
    {
        $this->client->loginUser(new InMemoryUser('grace', 'x', ['ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER']));
        $token = $this->token($this->client->request('GET', '/assessment/admin'));
        $path = tempnam(sys_get_temp_dir(), 'phil-assessment');
        \assert(\is_string($path));
        file_put_contents($path, "question_id,type,stem,correct\n");

        foreach ([\UPLOAD_ERR_INI_SIZE => 413, \UPLOAD_ERR_FORM_SIZE => 413, \UPLOAD_ERR_PARTIAL => 422, \UPLOAD_ERR_NO_TMP_DIR => 422] as $error => $status) {
            $this->client->request('POST', '/assessment/admin/import', ['_token' => $token], ['file' => new UploadedFile($path, 'questions.csv', 'text/csv', $error, true)]);
            self::assertResponseStatusCodeSame($status);
        }

        self::assertSelectorTextContains('[role=alert]', 'The file did not arrive whole: send it again.');
        unlink($path);

        $this->client->request('POST', '/assessment/admin/import', [], [], ['CONTENT_LENGTH' => '9000000']);
        self::assertResponseStatusCodeSame(413);
        self::assertSelectorTextContains('[role=alert]', 'This file is larger than 1 MiB');

        $this->client->request('POST', '/assessment/admin/import');
        self::assertResponseStatusCodeSame(403);
    }

    public function testEachPageIsAWholePageInTheLayout(): void
    {
        $this->importDocument();
        $crawler = $this->client->request('GET', '/assessment/admin');

        self::assertSame('Question bank', $crawler->filter('head title')->text());
        self::assertSame('en', $crawler->filter('html')->attr('lang'));
        self::assertCount(1, $crawler->filter('main > section.phil-assessment'));
        self::assertSame('width=device-width, initial-scale=1', $crawler->filter('meta[name=viewport]')->attr('content'));

        $crawler = $this->start('ada', 'quiz');
        self::assertSame('General knowledge', $crawler->filter('head title')->text());
        self::assertSame('1 point', $crawler->filter('#phil-assessment-q0-points')->text());
    }

    public function testCertaintyIsAskedBesideEachAnswer(): void
    {
        $this->importDocument();
        $crawler = $this->start('ada', 'sure');
        $form = $crawler->selectButton('Send the attempt')->form();
        $form['answers[0]'] = 'true';
        $form['certainty[0]'] = '3';
        $this->client->submit($form);
        $crawler = $this->client->followRedirect();

        self::assertSame('Total: 3 out of 3.', $crawler->filter('.phil-assessment__total')->text());
        self::assertSelectorTextContains('section', 'Certainty 3');
    }

    private function importDocument(?string $json = null): void
    {
        $this->client->loginUser(new InMemoryUser('grace', 'x', ['ROLE_ASSESSMENT_GRADER', 'ROLE_ASSESSMENT_MANAGER']));
        $crawler = $this->client->request('GET', '/assessment/admin');
        $this->client->submit($crawler->filter('form')->form(['document' => $json ?? Documents::json()]));
    }

    private function start(string $person, string $assessment): Crawler
    {
        $this->client->loginUser(new InMemoryUser($person, 'x', ['ROLE_USER']));
        $crawler = $this->client->request('GET', '/assessment/'.$assessment);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form')->form());
        self::assertResponseRedirects();

        return $this->client->followRedirect();
    }

    /** The identifier of the attempt and the token are random: either may hold the digits of an answer. */
    private function withoutRandomValues(Crawler $crawler, string $html): string
    {
        $action = (string) $crawler->filter('#phil-assessment-form')->attr('action');
        self::assertSame(1, preg_match('/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}/', $action, $id));
        $token = $this->token($crawler);
        self::assertNotSame('', $token);
        $stripped = str_replace([$id[0], $token], ['{id}', '{token}'], $html, $count);
        self::assertGreaterThanOrEqual(2, $count);

        return $stripped;
    }

    private function token(Crawler $crawler): string
    {
        return (string) $crawler->filter('input[name=_token]')->attr('value');
    }

    private function kernel(): TestKernel
    {
        $kernel = $this->client->getKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);

        return $kernel;
    }
}
