<?php

declare(strict_types=1);

namespace Phil\Credits\Format;

use Phil\CreationDisclosure\CreationDisclosure;
use Phil\CreationDisclosure\Exception\InvalidDisclosure;
use Phil\Credits\Attribution;
use Phil\Credits\Contributor;
use Phil\Credits\ContributorKind;
use Phil\Credits\Credit;
use Phil\Credits\CreditGroup;
use Phil\Credits\Credits;
use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Internal\Reader;
use Phil\Credits\License;
use Phil\Credits\LocalizedText;
use Phil\Credits\Relator;
use Phil\Credits\Rights;
use Phil\Credits\RightsStatus;
use Phil\Credits\Role;
use Phil\Credits\StandardGroup;

/**
 * The stored form of the credits, for a JSON column beside the work or a file. A key whose value is unknown is not
 * written. A role is its MARC code, or its words by language with the nearest code; a heading is the value of a
 * standard group, or its words by language.
 */
final class CreditsJson
{
    /**
     * @throws InvalidCredits when the text would be over 16 MiB
     */
    public static function encode(Credits $credits): string
    {
        return Reader::write(self::toArray($credits));
    }

    /**
     * @throws InvalidCredits when the text is not JSON, is over 16 MiB, or does not hold valid credits
     */
    public static function decode(string $json): Credits
    {
        return self::fromArray(Reader::json($json));
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(Credits $credits): array
    {
        return [
            'rights' => self::writeRights($credits->rights),
            'groups' => array_map(static fn (CreditGroup $group): array => [
                'id' => $group->id,
                'heading' => $group->heading instanceof StandardGroup ? $group->heading->value : $group->heading->texts,
                'showRoles' => $group->showRoles,
                'credits' => array_map(self::writeCredit(...), $group->credits),
            ], $credits->groups),
            'attributions' => array_map(static fn (Attribution $attribution): array => [
                'id' => $attribution->id,
                'mention' => $attribution->mention,
                'rights' => self::writeRights($attribution->rights),
                ...self::known(['title' => $attribution->title, 'url' => $attribution->url, 'changes' => $attribution->changes?->texts]),
            ], $credits->attributions),
            ...self::known(['disclosure' => $credits->disclosure instanceof CreationDisclosure && [] !== $credits->disclosure->parts() ? $credits->disclosure->toArray() : null]),
        ];
    }

    /**
     * @throws InvalidCredits when the data does not hold valid credits, with the place of the first error
     */
    public static function fromArray(mixed $data): Credits
    {
        $root = Reader::object($data, '', ['rights', 'groups', 'attributions'], ['disclosure']);

        return Credits::of(
            self::rights($root['rights'], 'rights'),
            Reader::list($root['groups'], 'groups', self::group(...)),
            Reader::list($root['attributions'], 'attributions', self::attribution(...)),
            \array_key_exists('disclosure', $root) ? self::disclosure($root['disclosure']) : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function writeRights(Rights $rights): array
    {
        return [
            'status' => $rights->status->value,
            ...self::known([
                'holder' => $rights->holder,
                'year' => $rights->year,
                'license' => $rights->license instanceof License ? self::known(['name' => $rights->license->name, 'url' => $rights->license->url]) : null,
                'conditions' => $rights->conditions?->texts,
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function writeCredit(Credit $credit): array
    {
        $contributor = $credit->contributor;

        return [
            'kind' => $contributor->kind->value,
            'name' => $contributor->name,
            ...self::known(['sortName' => $contributor->sortName, 'url' => $contributor->url]),
            'roles' => array_map(static fn (Role $role): string|array|null => $role->label instanceof LocalizedText
                ? ['label' => $role->label->texts, ...self::known(['nearest' => $role->relator?->value])]
                : $role->relator?->value, $credit->roles),
            ...self::known(['note' => $credit->note?->texts]),
        ];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function known(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => null !== $value);
    }

    private static function rights(mixed $data, string $path): Rights
    {
        $rights = Reader::object($data, $path, ['status'], ['holder', 'year', 'license', 'conditions']);
        $status = Reader::case($rights['status'], $path.'.status', RightsStatus::class);
        $holder = Reader::optionalString($rights, 'holder', $path);
        $year = Reader::optionalInt($rights, 'year', $path);
        $license = \array_key_exists('license', $rights) ? self::license($rights['license'], $path.'.license') : null;
        $conditions = self::optionalText($rights, 'conditions', $path);

        if ($license instanceof License && !\in_array($status, [RightsStatus::Licensed, RightsStatus::PublicDomain], true)) {
            throw InvalidCredits::at($path.'.license', 'a licence with a status that has none');
        }

        if (RightsStatus::PublicDomain === $status && (null !== $holder || null !== $year)) {
            throw InvalidCredits::at($path, 'a holder or a year in the public domain');
        }

        return Reader::build($path, static fn (): Rights => match ($status) {
            RightsStatus::ToConfirm => Rights::toConfirm($holder, $year, $conditions),
            RightsStatus::Reserved => Rights::reserved($holder ?? throw InvalidCredits::because('rights reserved without a holder'), $year, $conditions),
            RightsStatus::Licensed => Rights::licensed($license ?? throw InvalidCredits::because('a licensed work without its licence'), $holder, $year, $conditions),
            RightsStatus::Permission => Rights::permission($holder, $year, $conditions),
            RightsStatus::PublicDomain => Rights::publicDomain($license, $conditions),
        });
    }

    private static function license(mixed $data, string $path): License
    {
        $license = Reader::object($data, $path, ['name'], ['url']);

        return Reader::build($path, static fn (): License => License::of(Reader::string($license['name'], $path.'.name'), Reader::optionalString($license, 'url', $path)));
    }

    private static function group(mixed $data, string $path): CreditGroup
    {
        $group = Reader::object($data, $path, ['id', 'heading', 'showRoles', 'credits']);
        $heading = \is_string($group['heading']) ? Reader::case($group['heading'], $path.'.heading', StandardGroup::class) : self::text($group['heading'], $path.'.heading');

        return Reader::build($path, static fn (): CreditGroup => CreditGroup::of(
            Reader::string($group['id'], $path.'.id'),
            $heading,
            Reader::list($group['credits'], $path.'.credits', self::credit(...)),
            Reader::bool($group['showRoles'], $path.'.showRoles'),
        ));
    }

    private static function credit(mixed $data, string $path): Credit
    {
        $credit = Reader::object($data, $path, ['kind', 'name', 'roles'], ['sortName', 'url', 'note']);

        return Reader::build($path, static fn (): Credit => Credit::of(
            Contributor::of(
                Reader::case($credit['kind'], $path.'.kind', ContributorKind::class),
                Reader::string($credit['name'], $path.'.name'),
                Reader::optionalString($credit, 'sortName', $path),
                Reader::optionalString($credit, 'url', $path),
            ),
            Reader::list($credit['roles'], $path.'.roles', self::role(...)),
            self::optionalText($credit, 'note', $path),
        ));
    }

    private static function role(mixed $data, string $path): Role
    {
        if (\is_string($data)) {
            return Role::of(Reader::case($data, $path, Relator::class));
        }

        $role = Reader::object($data, $path, ['label'], ['nearest']);

        return Role::named(
            self::text($role['label'], $path.'.label'),
            \array_key_exists('nearest', $role) ? Reader::case($role['nearest'], $path.'.nearest', Relator::class) : null,
        );
    }

    private static function attribution(mixed $data, string $path): Attribution
    {
        $attribution = Reader::object($data, $path, ['id', 'mention', 'rights'], ['title', 'url', 'changes']);

        return Reader::build($path, static fn (): Attribution => Attribution::of(
            Reader::string($attribution['id'], $path.'.id'),
            Reader::string($attribution['mention'], $path.'.mention'),
            self::rights($attribution['rights'], $path.'.rights'),
            Reader::optionalString($attribution, 'title', $path),
            Reader::optionalString($attribution, 'url', $path),
            self::optionalText($attribution, 'changes', $path),
        ));
    }

    /**
     * @param array<string, mixed> $object
     */
    private static function optionalText(array $object, string $key, string $path): ?LocalizedText
    {
        return \array_key_exists($key, $object) ? self::text($object[$key], $path.'.'.$key) : null;
    }

    private static function text(mixed $data, string $path): LocalizedText
    {
        $texts = [];

        foreach (Reader::map($data, $path) as $language => $text) {
            $texts[$language] = Reader::string($text, $path.'.'.mb_substr($language, 0, 40));
        }

        return Reader::build($path, static fn (): LocalizedText => LocalizedText::of($texts));
    }

    private static function disclosure(mixed $data): CreationDisclosure
    {
        try {
            return CreationDisclosure::fromArray(Reader::map($data, 'disclosure'));
        } catch (InvalidDisclosure $invalidDisclosure) {
            throw InvalidCredits::at('disclosure', rtrim($invalidDisclosure->getMessage(), '.'));
        }
    }
}
