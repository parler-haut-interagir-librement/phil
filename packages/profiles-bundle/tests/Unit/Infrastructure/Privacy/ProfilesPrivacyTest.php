<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Infrastructure\Privacy;

use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Infrastructure\Privacy\ProfilesPrivacy;
use Phil\ProfilesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProfilesPrivacy::class)]
#[CoversClass(Profiles::class)]
final class ProfilesPrivacyTest extends TestCase
{
    public function testTheMemberIsExportedThenErasedAndTheReportStaysTheSame(): void
    {
        $world = new World();
        $world->profiles->create('ana', 'Ana', Audience::OnlyMe);
        $world->profiles->changePronouns('ana', 'she/her', Audience::Public);
        $world->profiles->changeBio('ana', 'Plays the harp.', Audience::OnlyMe);
        $world->profiles->changeLinks('ana', ['https://blog.example/', 'https://site.example/']);
        $world->profiles->changeField('ana', 'city', 'Laval', Audience::OnlyMe);
        $world->profiles->create('bo', 'Bo');

        $world->clock->modify('2026-12-02 11:00 UTC');
        $world->repository->markVerified('ana', ['https://blog.example/'], $world->clock->now());
        $world->profiles->rename('ana', 'Ana Lopes');

        // The application no longer declares the field: what the member wrote in it is still theirs.
        $privacy = new ProfilesPrivacy(new Profiles($world->repository, new FieldDefinitions([]), $world->clock));
        $ana = DataSubject::fromString('ana');

        self::assertSame('profiles', $privacy->module()->value);
        self::assertSame([
            'profile' => [
                'display_name' => 'Ana Lopes',
                'audience' => 'only_me',
                'listed' => false,
                'pronouns' => 'she/her',
                'pronouns_audience' => 'public',
                'bio' => 'Plays the harp.',
                'bio_audience' => 'only_me',
                'links' => [
                    ['url' => 'https://blog.example/', 'verified_at' => '2026-12-02T11:00:00+00:00'],
                    ['url' => 'https://site.example/', 'verified_at' => null],
                ],
                'links_audience' => 'members',
                'created_at' => '2026-12-02T10:00:00+00:00',
                'updated_at' => '2026-12-02T11:00:00+00:00',
            ],
            'fields' => [['name' => 'city', 'value' => 'Laval', 'audience' => 'only_me']],
            'previous_names' => [['name' => 'Ana', 'changed_at' => '2026-12-02T11:00:00+00:00']],
        ], $privacy->export($ana));

        $report = $privacy->erase($ana);

        self::assertSame([
            'phil_profiles_profile' => ErasureEffect::Deleted,
            'phil_profiles_field' => ErasureEffect::Deleted,
            'phil_profiles_name_change' => ErasureEffect::Deleted,
        ], $report->effects);
        self::assertSame([], $privacy->export($ana));
        self::assertSame('Bo', $world->repository->find('bo')?->displayName());
        self::assertEquals($report, $privacy->erase($ana));
    }

    public function testOnlyWhatTheMemberHasIsExported(): void
    {
        $world = new World();
        $world->profiles->create('ana', 'Ana');

        self::assertSame(['profile'], array_keys(new ProfilesPrivacy($world->profiles)->export(DataSubject::fromString('ana'))));
    }

    public function testASubjectThatCannotBeAMemberHasNothingHere(): void
    {
        $privacy = new ProfilesPrivacy(new World()->profiles);
        $address = DataSubject::fromString('ana@example.org');

        self::assertSame([], $privacy->export($address));
        self::assertSame('profiles', $privacy->erase($address)->module->value);
    }
}
