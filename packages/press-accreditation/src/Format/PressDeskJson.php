<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Format;

use DateTimeImmutable;
use Phil\PressAccreditation\AccreditationPolicy;
use Phil\PressAccreditation\AccreditationRequest;
use Phil\PressAccreditation\Coverage;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Internal\Reader;
use Phil\PressAccreditation\Medium;
use Phil\PressAccreditation\PressDesk;
use Phil\PressAccreditation\Reason;
use Phil\PressAccreditation\Role;
use Phil\PressAccreditation\Status;
use Phil\PressAccreditation\Step;
use stdClass;

/**
 * The stored form of a desk, for a JSON column. Days are written YYYY-MM-DD, moments to the second with their
 * offset; a value that is not there — no last day to ask, no badge yet, no reviewer, no reason — is not written. The
 * requests are personal data: the column holding them is purged with the desk.
 */
final class PressDeskJson
{
    public static function encode(PressDesk $desk): string
    {
        return Reader::write(self::toArray($desk));
    }

    /**
     * @throws InvalidAccreditation when the text is not JSON, is too large, or does not hold a valid desk
     */
    public static function decode(string $json): PressDesk
    {
        return self::fromArray(Reader::json($json));
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(PressDesk $desk): array
    {
        $policy = $desk->policy;

        return [
            'event' => $desk->event,
            'endsOn' => Reader::writeDay($desk->endsOn),
            'policy' => [
                'roles' => array_map(static fn (Role $role): string => $role->value, $policy->roles),
                'minProofs' => $policy->minProofs,
                ...($policy->closesOn instanceof DateTimeImmutable ? ['closesOn' => Reader::writeDay($policy->closesOn)] : []),
                // An empty map is written as an object too, so that it reads back as the map it is.
                'capacity' => [] === $policy->capacity ? new stdClass() : $policy->capacity,
            ],
            'badgesIssued' => $desk->badgesIssued,
            'requests' => array_map(static fn (AccreditationRequest $request): array => [
                'applicant' => $request->applicant,
                'badgeName' => $request->badgeName,
                'outlet' => $request->outlet,
                'role' => $request->role->value,
                'media' => array_map(static fn (Medium $medium): string => $medium->value, $request->media),
                'proofs' => $request->proofs,
                ...(null === $request->badge ? [] : ['badge' => $request->badge]),
                'steps' => array_map(static fn (Step $step): array => [
                    'status' => $step->status->value,
                    'at' => Reader::writeMoment($step->at),
                    ...(null === $step->by ? [] : ['by' => $step->by]),
                    ...($step->reason instanceof Reason ? ['reason' => $step->reason->value] : []),
                ], $request->steps),
            ], $desk->requests),
            'coverage' => array_map(static fn (Coverage $piece): array => [
                'outlet' => $piece->outlet,
                'url' => $piece->url,
                'medium' => $piece->medium->value,
            ], $desk->coverage),
        ];
    }

    /**
     * @throws InvalidAccreditation when the data does not hold a valid desk
     */
    public static function fromArray(mixed $data): PressDesk
    {
        $desk = Reader::object($data, '', ['event', 'endsOn', 'policy', 'badgesIssued', 'requests', 'coverage']);
        $policy = self::readPolicy($desk['policy']);
        $requests = [];

        foreach (Reader::list($desk['requests'], 'requests') as $index => $request) {
            $requests[] = self::readRequest($request, 'requests['.$index.']');
        }

        $coverage = [];

        foreach (Reader::list($desk['coverage'], 'coverage') as $index => $piece) {
            $path = 'coverage['.$index.']';
            $piece = Reader::object($piece, $path, ['outlet', 'url', 'medium']);
            $coverage[] = Reader::build($path, static fn (): Coverage => Coverage::of(
                Reader::string($piece['outlet'], $path.'.outlet'),
                Reader::string($piece['url'], $path.'.url'),
                Reader::case($piece['medium'], $path.'.medium', Medium::class),
            ));
        }

        return Reader::build('', static fn (): PressDesk => PressDesk::of(
            Reader::string($desk['event'], 'event'),
            Reader::day($desk['endsOn'], 'endsOn'),
            $policy,
            $requests,
            $coverage,
            Reader::int($desk['badgesIssued'], 'badgesIssued'),
        ));
    }

    private static function readPolicy(mixed $data): AccreditationPolicy
    {
        $policy = Reader::object($data, 'policy', ['roles', 'minProofs', 'capacity'], ['closesOn']);
        $read = Reader::object($policy['capacity'], 'policy.capacity', [], array_map(static fn (Role $role): string => $role->value, Role::cases()));
        $capacity = [];

        foreach ($read as $role => $places) {
            $capacity[$role] = Reader::int($places, 'policy.capacity.'.$role);
        }

        return Reader::build('policy', static fn (): AccreditationPolicy => new AccreditationPolicy(
            Reader::cases($policy['roles'], 'policy.roles', Role::class),
            Reader::int($policy['minProofs'], 'policy.minProofs'),
            \array_key_exists('closesOn', $policy) ? Reader::day($policy['closesOn'], 'policy.closesOn') : null,
            $capacity,
        ));
    }

    private static function readRequest(mixed $data, string $path): AccreditationRequest
    {
        $request = Reader::object($data, $path, ['applicant', 'badgeName', 'outlet', 'role', 'media', 'proofs', 'steps'], ['badge']);
        $steps = [];

        foreach (Reader::list($request['steps'], $path.'.steps') as $index => $step) {
            $stepPath = $path.'.steps['.$index.']';
            $step = Reader::object($step, $stepPath, ['status', 'at'], ['by', 'reason']);
            $steps[] = Reader::build($stepPath, static fn (): Step => Step::of(
                Reader::case($step['status'], $stepPath.'.status', Status::class),
                Reader::moment($step['at'], $stepPath.'.at'),
                \array_key_exists('by', $step) ? Reader::string($step['by'], $stepPath.'.by') : null,
                \array_key_exists('reason', $step) ? Reader::case($step['reason'], $stepPath.'.reason', Reason::class) : null,
            ));
        }

        return Reader::build($path, static fn (): AccreditationRequest => AccreditationRequest::of(
            Reader::string($request['applicant'], $path.'.applicant'),
            Reader::string($request['badgeName'], $path.'.badgeName'),
            Reader::string($request['outlet'], $path.'.outlet'),
            Reader::case($request['role'], $path.'.role', Role::class),
            Reader::cases($request['media'], $path.'.media', Medium::class),
            Reader::strings($request['proofs'], $path.'.proofs'),
            \array_key_exists('badge', $request) ? Reader::int($request['badge'], $path.'.badge') : null,
            $steps,
        ));
    }
}
