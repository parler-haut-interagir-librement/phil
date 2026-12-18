<?php

declare(strict_types=1);

namespace Phil\SurveyBundle\Tests\Unit\Infrastructure;

use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use Phil\SurveyBundle\Domain\ValueObject\Questionnaire;
use Phil\SurveyBundle\Infrastructure\Privacy\SurveyPrivacy;
use Phil\SurveyBundle\Tests\Fixtures\Samples;
use Phil\SurveyBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SurveyPrivacy::class)]
final class PrivacyTest extends TestCase
{
    use AssertsRawErasure;

    public function testTheResponsesThatNameAPersonAreExportedAndErasedAndTheAnonymousOnesAreNot(): void
    {
        $stage = new Stage();
        $privacy = new SurveyPrivacy($stage->responses, $stage->participations);
        $signed = Questionnaire::fromArray(Samples::colour(['key' => 'signed', 'anonymity' => 'identified', 'addenda' => true]));
        $anonymous = Questionnaire::fromArray(Samples::colour(['key' => 'anonymous']));
        $receipt = $stage->submissions->submit($signed, ['colour' => 'red'], 'member:ann');
        $stage->addenda->add($signed, (string) $receipt->addendumToken, 'More');
        $stage->submissions->submit($anonymous, ['colour' => 'blue'], 'member:ann');
        $stage->submissions->submit($signed, ['colour' => 'blue'], 'member:bob');

        $ann = DataSubject::fromString('member:ann');

        self::assertSame('survey', $privacy->module()->value);
        self::assertSame([
            'responses' => [[
                'id' => $receipt->response,
                'questionnaire' => 'signed',
                'subject' => null,
                'submitted_at' => '2026-11-21T19:30:00+00:00',
                'ending' => 'thanks',
                'answers' => ['colour' => 'red'],
                'computed' => [],
                'addenda' => [['text' => 'More', 'added_at' => '2026-11-21T19:30:00+00:00']],
            ]],
            'participations' => [['questionnaire' => 'anonymous', 'subject' => null], ['questionnaire' => 'signed', 'subject' => null]],
        ], $privacy->export($ann));
        self::assertSame([], $privacy->export(DataSubject::fromString('member:nobody')));

        $report = $privacy->erase($ann);
        self::assertSame(['phil_survey_responses' => ErasureEffect::Deleted, 'phil_survey_participations' => ErasureEffect::Deleted], $report->effects);
        self::assertSame([], $privacy->export($ann));
        self::assertSame(1, $stage->responses->count('anonymous'));
        self::assertSame(1, $stage->responses->count('signed'));
        self::assertSame(0, $stage->rows('phil_survey_addenda'));
        self::assertTrue($stage->submissions->hasAnswered($signed, 'member:bob'));
    }

    /**
     * Read in the raw rows: neither a response that names the person, nor its addenda, nor the mark of a participation
     * is left; the anonymous response stays, which names nobody.
     */
    public function testTheErasureLeavesNothingOfThePersonInTheRawRows(): void
    {
        $stage = new Stage();
        $signed = Questionnaire::fromArray(Samples::colour(['key' => 'signed', 'anonymity' => 'identified', 'addenda' => true]));
        $anonymous = Questionnaire::fromArray(Samples::colour(['key' => 'anonymous']));
        $receipt = $stage->submissions->submit($signed, ['colour' => 'red'], 'member:ann-lee');
        $stage->addenda->add($signed, (string) $receipt->addendumToken, 'Un ajout de la main d’Ann');
        $stage->submissions->submit($anonymous, ['colour' => 'blue'], 'member:ann-lee');
        $stage->submissions->submit($signed, ['colour' => 'blue'], 'member:bob');

        $digest = $stage->participations->digest('member:ann-lee');

        self::assertErasureLeavesNoPersonalValue(
            $stage->connection,
            new SurveyPrivacy($stage->responses, $stage->participations),
            DataSubject::fromString('member:ann-lee'),
            PersonalColumns::named('phil_survey_responses', 'phil_survey_responses', ['respondent', 'addendum_digest'], ['respondent' => 'member:ann-lee']),
            PersonalColumns::named('phil_survey_participations', 'phil_survey_participations', ['respondent_digest'], ['respondent_digest' => $digest]),
        );
        self::assertSame(0, $stage->rows('phil_survey_addenda'), 'the addenda go with their response');
        self::assertSame(1, $stage->responses->count('anonymous'));
    }

    public function testAParticipationAboutASubjectNamesIt(): void
    {
        $stage = new Stage();
        $stage->connection->insert('phil_survey_participations', ['questionnaire' => 'talks', 'subject' => 'session:1', 'respondent_digest' => $stage->participations->digest('member:ann')]);

        self::assertSame(['participations' => [['questionnaire' => 'talks', 'subject' => 'session:1']]], new SurveyPrivacy($stage->responses, $stage->participations)->export(DataSubject::fromString('member:ann')));
    }
}
