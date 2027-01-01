<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ProfilesBundle\Domain\Contract\ProfileRepositoryInterface;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use Phil\ProfilesBundle\Domain\Identifier;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition;
use PHPUnit\Framework\TestCase;

/**
 * What every repository does, whatever keeps the rows.
 */
abstract class RepositoryContract extends TestCase
{
    abstract protected function store(): ProfileRepositoryInterface;

    /** Forgets the objects loaded, so that the next reads come from the store. */
    abstract protected function refresh(): void;

    public function testAProfileSavedAndFound(): void
    {
        $profile = new Profile('ana', 'Ana', new DateTimeImmutable('2026-12-02 10:00:00'), Audience::Public);
        $profile->changeLinks(['https://example.org'], Audience::Public, new DateTimeImmutable('2026-12-02 11:00:00'));
        $profile->markVerified(['https://example.org/'], new DateTimeImmutable('2026-12-02 12:00:00+00:00'));
        $this->store()->save($profile);
        $this->refresh();

        $found = $this->store()->find('ana');
        self::assertSame('Ana', $found?->displayName());
        self::assertSame(Audience::Public, $found->audience());
        self::assertEquals(new DateTimeImmutable('2026-12-02 12:00:00+00:00'), $found->links()[0]['verified_at']);
        self::assertNull($this->store()->find('bo'));
    }

    public function testTheFields(): void
    {
        $this->store()->save(new Profile('ana', 'Ana', new DateTimeImmutable()));
        $city = new FieldDefinition('city', FieldType::Line, 80, [], true);
        $website = new FieldDefinition('website', FieldType::Url);
        $this->store()->saveField(new ProfileField('ana', $website, 'https://example.org', Audience::Public));
        $this->store()->saveField(new ProfileField('ana', $city, 'Laval', Audience::Members));
        $this->store()->saveField(new ProfileField('bo', $city, 'Québec', Audience::Members));
        $this->refresh();

        self::assertSame(['city', 'website'], array_map(static fn (ProfileField $field): string => $field->name(), $this->store()->fields('ana')));
        self::assertSame('laval', $this->store()->field('ana', 'city')?->filterKey());
        self::assertNull($this->store()->field('ana', 'level'));

        $field = $this->store()->field('ana', 'city');
        self::assertNotNull($field);
        $field->change($city, 'Gatineau', Audience::Public);
        $this->store()->saveField($field);
        $this->refresh();
        self::assertSame('Gatineau', $this->store()->field('ana', 'city')?->value());

        $field = $this->store()->field('ana', 'city');
        self::assertNotNull($field);
        $field->clear(Audience::OnlyMe);
        $this->store()->saveField($field);
        $this->refresh();

        $field = $this->store()->field('ana', 'city');
        self::assertNotNull($field);
        self::assertSame(['', null, Audience::OnlyMe, true], [$field->value(), $field->filterKey(), $field->audience(), $field->isEmpty()]);
        self::assertFalse($this->store()->field('bo', 'city')?->isEmpty());
        $this->store()->removeField($field);
        $this->refresh();
        self::assertNull($this->store()->field('ana', 'city'));
        self::assertCount(1, $this->store()->fields('ana'));
        self::assertCount(1, $this->store()->fields('bo'));
    }

    public function testARemoval(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00:00');
        $city = new FieldDefinition('city');
        $this->store()->save(new Profile('ana', 'Ana', $at));
        $this->store()->save(new Profile('bo', 'Bo', $at));
        $this->store()->saveField(new ProfileField('ana', $city, 'Laval', Audience::Members));
        $this->store()->saveField(new ProfileField('bo', $city, 'Laval', Audience::Members));
        $this->store()->addNameChange(new DisplayNameChange('01JKPXFX000000000000000001', 'ana', 'A', $at), 10);
        $this->store()->addNameChange(new DisplayNameChange('01JKPXFX000000000000000002', 'bo', 'B', $at), 10);
        $this->refresh();

        $this->store()->remove('ana');
        $this->store()->remove('ghost');
        $this->refresh();

        self::assertNull($this->store()->find('ana'));
        self::assertSame([], $this->store()->fields('ana'));
        self::assertSame([], $this->store()->nameChanges('ana', 10));
        self::assertNotNull($this->store()->find('bo'));
        self::assertCount(1, $this->store()->fields('bo'));
        self::assertCount(1, $this->store()->nameChanges('bo', 10));
    }

    public function testTheDirectory(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00:00');
        $city = new FieldDefinition('city', FieldType::Line, 80, [], true);

        foreach ([['ana', 'ana', Audience::Public], ['bo', 'Bo', Audience::Members], ['cy', 'Cy', Audience::OnlyMe], ['di', 'Di', Audience::Public], ['ed', 'Bo', Audience::Public]] as [$member, $name, $audience]) {
            $profile = new Profile($member, $name, $at, $audience);
            $profile->list('di' !== $member, $at);
            $this->store()->save($profile);
        }

        $this->store()->saveField(new ProfileField('ana', $city, 'Laval', Audience::Public));
        $this->store()->saveField(new ProfileField('bo', $city, 'Laval', Audience::Members));
        $this->store()->saveField(new ProfileField('ed', $city, 'Laval', Audience::Members));
        $this->refresh();
        $members = static fn (array $profiles): array => array_map(static fn (Profile $profile): string => $profile->member(), $profiles);

        self::assertSame(['ana', 'ed'], $members($this->store()->directory([Audience::Public], [], 10, 0)));
        self::assertSame(['ana', 'bo', 'ed'], $members($this->store()->directory([Audience::Public, Audience::Members], [], 10, 0)));
        self::assertSame(['bo'], $members($this->store()->directory([Audience::Public, Audience::Members], [], 1, 1)));
        self::assertSame(['ana'], $members($this->store()->directory([Audience::Public], ['city' => 'laval'], 10, 0)));
        self::assertSame(['ana', 'bo', 'ed'], $members($this->store()->directory([Audience::Public, Audience::Members], ['city' => 'laval'], 10, 0)));
        self::assertSame([], $members($this->store()->directory([Audience::Public, Audience::Members], ['city' => 'laval', 'level' => 'x'], 10, 0)));
        self::assertSame([], $members($this->store()->directory([Audience::Public, Audience::Members], ['city' => 'québec'], 10, 0)));
    }

    public function testTheDirectoryReadsTheTwoWaysToWriteAnAccent(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00:00');
        $city = new FieldDefinition('city', FieldType::Line, 80, [], true);

        foreach ([['m1', "Zoe\u{0301}", "Que\u{0301}bec"], ['m2', 'Zoé', 'Québec'], ['m3', 'Zoey', 'Laval']] as [$member, $name, $value]) {
            $profile = new Profile($member, $name, $at, Audience::Public);
            $profile->list(true, $at);
            $this->store()->save($profile);
            $this->store()->saveField(new ProfileField($member, $city, $value, Audience::Public));
        }

        $this->refresh();
        $members = fn (array $filters): array => array_map(static fn (Profile $profile): string => $profile->member(), $this->store()->directory([Audience::Public], $filters, 10, 0));

        self::assertSame(['m3', 'm1', 'm2'], $members([]));
        self::assertSame(['m1', 'm2'], $members(['city' => Identifier::key('Québec')]));
        self::assertSame(['m1', 'm2'], $members(['city' => Identifier::key("Que\u{0301}bec")]));
        self::assertSame("Que\u{0301}bec", $this->store()->field('m1', 'city')?->value());
    }

    public function testALongNameFitsItsSortKey(): void
    {
        $profile = new Profile('ana', str_repeat("\u{FB2C}", 80), new DateTimeImmutable('2026-12-02 10:00:00'), Audience::Public);
        $profile->list(true, $profile->createdAt());
        $profile->rename(str_repeat("\u{FB2C}", 79), $profile->createdAt());
        $this->store()->save($profile);
        $this->refresh();

        self::assertCount(1, $this->store()->directory([Audience::Public], [], 10, 0));
    }

    public function testTheDirectoryIsSortedByNameThenMember(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00:00');

        foreach ([['m1', 'Zed'], ['m2', 'Amy'], ['m3', 'amy']] as [$member, $name]) {
            $profile = new Profile($member, $name, $at, Audience::Public);
            $profile->list(true, $at);
            $this->store()->save($profile);
        }

        $this->refresh();

        self::assertSame(['m2', 'm3', 'm1'], array_map(static fn (Profile $profile): string => $profile->member(), $this->store()->directory([Audience::Public], [], 10, 0)));
    }

    public function testTheHistoryOfNames(): void
    {
        $this->store()->addNameChange(new DisplayNameChange('01JKPXFX000000000000000001', 'ana', 'A1', new DateTimeImmutable('2026-12-01 10:00:00')), 3);
        $this->store()->addNameChange(new DisplayNameChange('01JKPXFX000000000000000002', 'ana', 'A2', new DateTimeImmutable('2026-12-02 10:00:00')), 3);
        $this->store()->addNameChange(new DisplayNameChange('01JKPXFX000000000000000003', 'bo', 'B1', new DateTimeImmutable('2026-12-02 10:00:00')), 3);
        $this->store()->addNameChange(new DisplayNameChange('01JKPXFX000000000000000004', 'ana', 'A3', new DateTimeImmutable('2026-12-03 10:00:00')), 3);
        $this->refresh();
        $names = static fn (array $changes): array => array_map(static fn (DisplayNameChange $change): string => $change->previous(), $changes);

        self::assertSame(['A3', 'A2', 'A1'], $names($this->store()->nameChanges('ana', 10)));
        self::assertSame(['A3'], $names($this->store()->nameChanges('ana', 1)));

        $this->store()->addNameChange(new DisplayNameChange('01JKPXFX000000000000000005', 'ana', 'A4', new DateTimeImmutable('2026-12-04 10:00:00')), 2);
        $this->refresh();
        self::assertSame(['A4', 'A3'], $names($this->store()->nameChanges('ana', 10)));
        self::assertSame(['B1'], $names($this->store()->nameChanges('bo', 10)));
    }
}
