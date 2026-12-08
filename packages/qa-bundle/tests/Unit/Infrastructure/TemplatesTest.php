<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\QaBundle\Application\QuestionPage;
use Phil\QaBundle\Domain\Enum\AnswerSort;
use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Enum\QuestionSort;
use Phil\QaBundle\Domain\Model\Answer;
use Phil\QaBundle\Domain\Model\Question;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * The templates the application renders from its own controllers, with strict variables so that a variable left out
 * that the template needs fails here rather than on a page.
 */
#[CoversNothing]
final class TemplatesTest extends TestCase
{
    private const string QUESTION = '01JKQ00000000000000000000A';

    private const string CANONICAL = '01JKQ00000000000000000000B';

    private const string ACCEPTED = '01JKA00000000000000000000A';

    private const string OTHER = '01JKA00000000000000000000B';

    public function testTheListingLinksEachQuestionWithItsCountsAndOffersTheOtherOrders(): void
    {
        $solved = $this->question(self::QUESTION, 'How do <loops> end?');
        $solved->countVotes(3);
        $solved->countAnswers(2);
        $solved->accept(self::ACCEPTED, 'bob');

        $closed = $this->question(self::CANONICAL, 'Why is that so?');
        $closed->close(CloseReason::OpinionBased, 'mod', new DateTimeImmutable('2026-12-02'));

        $html = $this->render('questions', [
            'questions' => [$solved, $closed],
            'section_title' => 'Algebra',
            'sort' => QuestionSort::Hot,
            'sort_urls' => ['hot' => '/q?sort=hot', 'newest' => '/q?sort=newest'],
            'names' => ['bob' => 'Bob'],
            'next_url' => '/q?page=2',
        ]);

        self::assertStringContainsString('<title>Algebra</title>', $html);
        self::assertStringContainsString('<strong aria-current="page">Hot</strong>', $html);
        self::assertStringContainsString('<a href="/q?sort=newest">Newest</a>', $html);
        self::assertMatchesRegularExpression('/<a href="\/phil_qa_question\?id='.self::QUESTION.'">How do &lt;loops&gt; end\?<\/a>\s+· 3 votes\s+· 2 answers\s+· solved\s+· Bob,/', $html);
        self::assertMatchesRegularExpression('/Why is that so\?<\/a>\s+· no vote\s+· no answer\s+· closed\s+· Bob,/', $html);
        self::assertStringContainsString('<time datetime="2026-12-01T10:00:00+00:00">2026-12-01</time>', $html);
        self::assertStringContainsString('<a href="/q?page=2" rel="next">Next</a>', $html);
        self::assertStringNotContainsString('rel="prev"', $html);
    }

    public function testAnEmptyListingSaysSoWithoutOrdersNorPages(): void
    {
        $html = $this->render('questions', ['questions' => [], 'sort' => QuestionSort::Newest, 'question_route' => 'q'], 'fr');

        self::assertStringContainsString('<h1>Questions</h1>', $html);
        self::assertStringContainsString('Aucune question pour l’instant.', $html);
        self::assertStringNotContainsString('<nav', $html);
        self::assertStringContainsString('/q?id='.self::QUESTION, $this->render('questions', ['questions' => [$this->question(self::QUESTION, 'Title of it')], 'sort' => QuestionSort::Newest, 'question_route' => 'q']));
    }

    public function testThePageShowsTheAcceptedAnswerFirstAndWhatTheReaderVotedFor(): void
    {
        $question = $this->question(self::QUESTION, 'How do loops end?');
        $question->accept(self::ACCEPTED, 'ada');

        $accepted = new Answer(self::ACCEPTED, self::QUESTION, 'bob', "With a <break>\nor a condition.", new DateTimeImmutable('2026-12-01 11:00'));
        $accepted->countVotes(1);

        $other = new Answer(self::OTHER, self::QUESTION, 'cy', 'Never.', new DateTimeImmutable('2026-12-01 12:00'));
        $other->revise('Never, sometimes.', new DateTimeImmutable('2026-12-01 13:00'));

        $html = $this->render('question', [
            'page' => new QuestionPage($question, $accepted, [$other]),
            'voted' => [self::ACCEPTED],
            'sort' => AnswerSort::Votes,
            'sort_urls' => ['votes' => '/a?sort=votes', 'oldest' => '/a?sort=oldest'],
            'names' => ['bob' => 'Bob'],
            'json_ld' => '{"@type":"QAPage"}',
        ]);

        self::assertStringContainsString('<script type="application/ld+json">{"@type":"QAPage"}</script>', $html);
        self::assertStringContainsString('<h2 id="answers">2 answers</h2>', $html);
        self::assertStringContainsString('<strong aria-current="page">Best</strong>', $html);
        self::assertStringContainsString('<a href="/a?sort=oldest">Oldest</a>', $html);
        self::assertMatchesRegularExpression('/<article id="answer-'.self::ACCEPTED.'" class="accepted">\s+<p><strong>Accepted answer<\/strong><\/p>\s+<div>With a &lt;break&gt;<br \/>\nor a condition.<\/div>\s+<p>\s+1 vote · you voted for it\s+· Bob,/', $html);
        self::assertMatchesRegularExpression('/<article id="answer-'.self::OTHER.'">\s+<div>Never, sometimes.<\/div>\s+<p>\s+no vote\s+· cy,.*?<\/time>\s+· edited/s', $html);
        self::assertLessThan(strpos($html, 'answer-'.self::OTHER), strpos($html, 'answer-'.self::ACCEPTED));
        self::assertStringNotContainsString('class="closed"', $html);
    }

    public function testAClosedDuplicateLinksItsOriginalAndOffersNoAnswerForm(): void
    {
        $question = $this->question(self::QUESTION, 'How do loops end?');
        $question->close(CloseReason::Duplicate, 'mod', new DateTimeImmutable('2026-12-02'), self::CANONICAL);

        $page = new QuestionPage($question, null, []);

        $html = $this->render('question', ['page' => $page, 'sort' => AnswerSort::Votes], 'fr');

        self::assertMatchesRegularExpression('/Cette question est fermée : elle a déjà été posée.\s+<a href="\/phil_qa_question\?id='.self::CANONICAL.'">Voir la question d’origine<\/a>/', $html);
        self::assertStringContainsString('aucune réponse', $html);
        self::assertStringNotContainsString('ld+json', $html);

        $override = '{% extends "@PhilQa/question.html.twig" %}{% block answer_form %}<form>answer</form>{% endblock %}';
        self::assertStringNotContainsString('<form>answer</form>', $this->render('override', ['page' => $page, 'sort' => AnswerSort::Votes], 'en', $override));
    }

    public function testTheApplicationRendersTheBodiesAndPutsItsFormsInTheBlocks(): void
    {
        $question = $this->question(self::QUESTION, 'How do loops end?');
        $answer = new Answer(self::OTHER, self::QUESTION, 'cy', 'Never.', new DateTimeImmutable('2026-12-01 12:00'));
        $override = '{% extends "@PhilQa/question.html.twig" %}'
            .'{% block post_body %}<em>{{ post.id }}</em>{% endblock %}'
            .'{% block post_actions %}<form>vote {{ post.id }}</form>{% endblock %}'
            .'{% block answer_form %}<form>answer</form>{% endblock %}';

        $html = $this->render('override', ['page' => new QuestionPage($question, null, [$answer]), 'sort' => AnswerSort::Votes], 'en', $override);

        self::assertStringContainsString('<div><em>'.self::QUESTION.'</em></div>', $html);
        self::assertStringContainsString('<div><em>'.self::OTHER.'</em></div>', $html);
        self::assertStringContainsString('<form>vote '.self::QUESTION.'</form>', $html);
        self::assertStringContainsString('<form>vote '.self::OTHER.'</form>', $html);
        self::assertStringContainsString('<form>answer</form>', $html);
        self::assertStringNotContainsString('Never.', $html);
    }

    public function testBothLanguagesNameEveryCaseTheTemplatesTranslate(): void
    {
        $catalogues = [];

        foreach (['en', 'fr'] as $locale) {
            $catalogue = require \dirname(__DIR__, 3).'/translations/phil_qa+intl-icu.'.$locale.'.php';
            self::assertIsArray($catalogue);
            $catalogues[$locale] = $catalogue;
        }

        self::assertSame(array_keys($catalogues['en']), array_keys($catalogues['fr']));

        foreach ([...array_map(static fn (QuestionSort $case): string => 'sort.'.$case->value, QuestionSort::cases()), ...array_map(static fn (AnswerSort $case): string => 'answer_sort.'.$case->value, AnswerSort::cases()), ...array_map(static fn (CloseReason $case): string => 'close.'.$case->value, CloseReason::cases())] as $key) {
            self::assertArrayHasKey($key, $catalogues['en']);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, string $locale = 'en', string $override = ''): string
    {
        $root = \dirname(__DIR__, 3);
        $files = new FilesystemLoader();
        $files->addPath($root.'/templates', 'PhilQa');

        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_qa+intl-icu.'.$language.'.php', $language, 'phil_qa+intl-icu');
        }

        $twig = new Environment(new ChainLoader([new ArrayLoader(['override' => $override]), $files]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('path', static fn (string $route, array $parameters = []): string => '/'.$route.'?'.http_build_query($parameters)));

        return $twig->render('override' === $template ? 'override' : '@PhilQa/'.$template.'.html.twig', $context);
    }

    private function question(string $id, string $title): Question
    {
        return new Question($id, 'course-1', 'bob', $title, 'The body.', new DateTimeImmutable('2026-12-01 10:00', new DateTimeZone('UTC')));
    }
}
