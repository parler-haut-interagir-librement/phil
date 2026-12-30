<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Tests\Unit\Application;

use Phil\CoursesBundle\Application\ActivityType\ScormActivity;
use Phil\CoursesBundle\Application\Cmi5\Cmi5Launcher;
use Phil\CoursesBundle\Application\ContentSignatures;
use Phil\CoursesBundle\Application\ContentUrls;
use Phil\CoursesBundle\Application\Xapi\XapiLauncher;
use Phil\CoursesBundle\Domain\Exception\ActivityUnavailable;
use Phil\CoursesBundle\Domain\Exception\InvalidCourse;
use Phil\CoursesBundle\Domain\Model\Activity;
use Phil\CoursesBundle\Domain\ValueObject\ActivityId;
use Phil\CoursesBundle\Domain\ValueObject\CourseId;
use Phil\CoursesBundle\Domain\ValueObject\LearnerId;
use Phil\CoursesBundle\Infrastructure\Doctrine\CourseTables;
use Phil\CoursesBundle\Tests\Unit\Fixture\FixedEndpoints;
use Phil\CoursesBundle\Tests\Unit\Fixture\Store;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The signature of the prefix of a launch, against values worked out by hand, and the launches that are refused, before
 * anything is opened, when no content origin is configured.
 */
#[CoversClass(ContentSignatures::class)]
#[CoversClass(ContentUrls::class)]
#[CoversClass(ScormActivity::class)]
#[CoversClass(Cmi5Launcher::class)]
#[CoversClass(XapiLauncher::class)]
final class ContentSignaturesTest extends TestCase
{
    public function testTheSignatureIsTheHmacOfTheCourseTheLaunchAndTheExpiryUnderTheKeyOfTheUsage(): void
    {
        $signatures = new ContentSignatures(new MockClock('2026-11-13 10:00:00 UTC'), Store::SECRET);

        self::assertSame('1794571200.wct3wKZSdAjFEd9WVFrBt8jfT7nYijipEqprEpEtMuk.l', $signatures->prefix(CourseId::of('c'), 'l'));
        self::assertSame('1794571200.5-44Y546fYgtW5iPipYFXKVns0mwYGgVgW49emtd5tw.a.b', $signatures->prefix(CourseId::of('c'), 'a.b'));
        self::assertTrue($signatures->allows('1794571200.wct3wKZSdAjFEd9WVFrBt8jfT7nYijipEqprEpEtMuk.l', 'c'));
        self::assertFalse($signatures->allows('1794571200.wct3wKZSdAjFEd9WVFrBt8jfT7nYijipEqprEpEtMuk.l', 'd'));
    }

    public function testWhatAFormerSecretSignedHoldsUntilItExpires(): void
    {
        $clock = new MockClock('2026-11-13 10:00:00 UTC');
        $former = new ContentSignatures($clock, 'former', 60);
        $prefix = $former->prefix(CourseId::of('c'), 'l');
        $signatures = new ContentSignatures($clock, 'current', 60, ['later', 'former', 'older']);

        self::assertTrue($signatures->allows($prefix, 'c'));
        self::assertFalse($signatures->allows($prefix, 'd'));
        self::assertFalse(new ContentSignatures($clock, 'current', 60)->allows($prefix, 'c'), 'The former secret is not listed.');
        self::assertFalse($former->allows($signatures->prefix(CourseId::of('c'), 'l'), 'c'), 'The current secret signs.');

        $clock->sleep(61);
        self::assertFalse($signatures->allows($prefix, 'c'));
    }

    public function testALaunchWithDotsIsKeptWhole(): void
    {
        $signatures = new ContentSignatures(new MockClock('2026-11-13 10:00:00 UTC'), Store::SECRET);

        self::assertTrue($signatures->allows($signatures->prefix(CourseId::of('c'), 'a.b.c'), 'c'));
    }

    public function testWhatIsNotShapedAsAPrefixIsRefused(): void
    {
        $signatures = new ContentSignatures(new MockClock('2026-11-13 10:00:00 UTC'), Store::SECRET);

        foreach (['garbage', '', '12', '12.abc'] as $prefix) {
            self::assertFalse($signatures->allows($prefix, 'c'), $prefix);
        }
    }

    public function testThePrefixHoldsToTheSecondItExpiresAt(): void
    {
        $clock = new MockClock('2026-11-13 10:00:00 UTC');
        $signatures = new ContentSignatures($clock, Store::SECRET, 1);
        $prefix = $signatures->prefix(CourseId::of('c'), 'l');

        self::assertStringStartsWith('1794564001.', $prefix);
        self::assertTrue($signatures->allows($prefix, 'c'));

        $clock->sleep(1);
        self::assertTrue($signatures->allows($prefix, 'c'));

        $clock->sleep(1);
        self::assertFalse($signatures->allows($prefix, 'c'));
    }

    public function testTheContentOriginIsNotOnLocalhostUnlessAllowed(): void
    {
        $this->expectException(InvalidCourse::class);
        $this->expectExceptionMessageMatches('/^The base URL of the content origin is not an address: /');

        new ContentUrls('http://content.localhost', new ContentSignatures(new MockClock('2026-11-13 10:00:00 UTC'), Store::SECRET));
    }

    public function testAScormActivityWithoutAContentOriginOpensNoAttempt(): void
    {
        $store = new Store();
        $course = $store->courses->create('Carving');
        $module = $store->courses->addModule($course->id, 'Chisels');
        $activity = $store->courses->addActivity($module->id, 'A', 'scorm', ['path' => 'a.html', 'scorm_version' => 'scorm12']);
        $enrollment = $store->enrollments->enroll($course->id, LearnerId::of('ada'));
        $type = new ScormActivity(Store::contentUrls(null), $store->scorm);

        try {
            $type->launch($activity, $enrollment);
            self::fail('The activity is launched.');
        } catch (ActivityUnavailable $activityUnavailable) {
            self::assertStringContainsString('"phil_courses.content.base_url"', $activityUnavailable->getMessage());
        }

        self::assertSame(0, $store->connection->fetchOne('SELECT COUNT(*) FROM '.CourseTables::SCORM_ATTEMPT));
    }

    public function testAScormActivityWithoutALaunchFileIsRefusedBeforeTheRunTimeIsAsked(): void
    {
        $store = new Store();
        $course = $store->courses->create('Carving');
        $module = $store->courses->addModule($course->id, 'Chisels');
        $bare = new Activity(ActivityId::of('bare'), $course->id, $module->id, 'Bare', 'scorm', 0, ['scorm_version' => 'scorm12']);
        $enrollment = $store->enrollments->enroll($course->id, LearnerId::of('ada'));
        $type = new ScormActivity(Store::contentUrls(), $store->scorm);

        foreach ([$type->launch(...), $type->review(...)] as $open) {
            try {
                $open($bare, $enrollment);
                self::fail('The activity is opened.');
            } catch (ActivityUnavailable $activityUnavailable) {
                self::assertSame('The SCORM activity "bare" names no launch file.', $activityUnavailable->getMessage());
            }
        }

        self::assertSame(0, $store->connection->fetchOne('SELECT COUNT(*) FROM '.CourseTables::SCORM_ATTEMPT));
    }

    public function testACmi5UnitAndAnXapiActivityWithoutAContentOriginOpenNoSession(): void
    {
        $store = new Store();
        $course = $store->courses->create('Carving');
        $module = $store->courses->addModule($course->id, 'Chisels');
        $cmi5 = $store->courses->addActivity($module->id, 'U', 'cmi5', ['au_id' => 'https://example.org/aus/u', 'path' => 'u.html']);
        $xapi = $store->courses->addActivity($module->id, 'X', 'xapi', ['activity_id' => 'urn:x', 'path' => 'x.html']);
        $enrollment = $store->enrollments->enroll($course->id, LearnerId::of('ada'));
        $urls = Store::contentUrls(null);

        foreach ([
            [new Cmi5Launcher($store->sessionStore, $store->statements, new FixedEndpoints(), $urls, $store->settings, $store->clock), $cmi5],
            [new XapiLauncher($store->sessionStore, $store->tokens, new FixedEndpoints(), $urls, $store->settings, $store->clock), $xapi],
        ] as [$launcher, $activity]) {
            try {
                $launcher->launch($activity, $enrollment);
                self::fail('The activity is launched.');
            } catch (ActivityUnavailable $activityUnavailable) {
                self::assertStringContainsString('"phil_courses.content.base_url"', $activityUnavailable->getMessage());
            }

            self::assertSame([], $store->sessionStore->open($enrollment->id, $activity->id));
        }
    }
}
