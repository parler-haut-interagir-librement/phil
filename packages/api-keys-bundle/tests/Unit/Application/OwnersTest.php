<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\ApiKeysBundle\Application\ApiTokens;
use Phil\ApiKeysBundle\Application\Exception\TokenNotFound;
use Phil\ApiKeysBundle\Application\Exception\UnknownScope;
use Phil\ApiKeysBundle\Application\IssuedToken;
use Phil\ApiKeysBundle\Application\OwnerTypes;
use Phil\ApiKeysBundle\Application\ScopeCatalogue;
use Phil\ApiKeysBundle\Application\TokenHasher;
use Phil\ApiKeysBundle\Application\TokenListing;
use Phil\ApiKeysBundle\Domain\Contract\ApiTokenRepository;
use Phil\ApiKeysBundle\Domain\Event\TokenRevoked;
use Phil\ApiKeysBundle\Domain\Exception\InvalidTokenValue;
use Phil\ApiKeysBundle\Domain\Model\ApiToken;
use Phil\ApiKeysBundle\Domain\Token\TokenFormat;
use Phil\ApiKeysBundle\Domain\Token\TokenOwner;
use Phil\ApiKeysBundle\Tests\Unit\Fixture\DetachedRepository;
use Phil\ApiKeysBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\ApiKeysBundle\Tests\Unit\Fixture\Tokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Tokens of members, organisations and applications.
 */
#[CoversClass(TokenOwner::class)]
#[CoversClass(OwnerTypes::class)]
#[CoversClass(ApiTokens::class)]
#[CoversClass(ApiToken::class)]
final class OwnersTest extends TestCase
{
    public function testAnOwnerIsATypeAndAnIdentifier(): void
    {
        $owner = new TokenOwner('organization', 'acme');
        $member = TokenOwner::user('acme');

        self::assertSame(['organization', 'acme'], [$owner->type, $owner->id]);
        self::assertSame(['user', 'acme'], [$member->type, $member->id]);
        self::assertFalse($owner->isUser());
        self::assertTrue($member->isUser());
        self::assertFalse($owner->equals($member));
        self::assertFalse($owner->equals(new TokenOwner('organization', 'acme2')));
        self::assertTrue($owner->equals(new TokenOwner('organization', 'acme')));
        self::assertSame($owner, TokenOwner::of($owner));
        self::assertTrue(TokenOwner::of('acme')->equals($member));
        self::assertSame('a', new TokenOwner('a', str_repeat('x', 180))->type);
        self::assertSame('a_1'.str_repeat('b', 29), new TokenOwner('a_1'.str_repeat('b', 29), 'x')->type);
        self::assertSame([32, 180], [TokenOwner::TYPE_MAX_LENGTH, TokenOwner::ID_MAX_LENGTH]);
    }

    public function testAnOwnerOutOfShapeIsRefused(): void
    {
        foreach ([
            'The type of a token owner is a lowercase letter followed by up to 31 lowercase letters, digits or "_".' => [['Org', 'a'], ['1org', 'a'], ['', 'a'], ['a'.str_repeat('b', 32), 'a'], ["org\n", 'a'], ['org-x', 'a']],
            'The owner of a token is 1 to 180 bytes.' => [['org', ''], ['org', str_repeat('x', 181)]],
        ] as $message => $cases) {
            foreach ($cases as [$type, $id]) {
                try {
                    new TokenOwner($type, $id);
                    self::fail(\sprintf('"%s" "%s" was accepted.', $type, $id));
                } catch (InvalidTokenValue $invalidTokenValue) {
                    self::assertSame($message, $invalidTokenValue->getMessage());
                }
            }
        }
    }

    public function testTheOwnerTypesAndTheirScopes(): void
    {
        $types = new OwnerTypes(['organization' => ['billing'], 'application' => null]);

        self::assertSame(['user', 'organization', 'application'], $types->names());
        self::assertTrue($types->has('user'));
        self::assertTrue($types->has('application'));
        self::assertFalse($types->has('team'));
        self::assertNull($types->scopes('user'));
        self::assertSame(['billing'], $types->scopes('organization'));
        self::assertNull($types->scopes('application'));
        self::assertSame(['user'], new OwnerTypes()->names());

        $types->check(new TokenOwner('organization', 'acme'), ['billing']);
        $types->check(new TokenOwner('organization', 'acme'), []);
        $types->check(new TokenOwner('application', 'ci'), ['billing', 'projects:write']);
        $types->check(TokenOwner::user('ada'), ['billing', 'projects:write']);

        foreach ([
            'A token of the owner type "organization" does not hold the scope "projects:read".' => static fn () => $types->check(new TokenOwner('organization', 'acme'), ['billing', 'projects:read']),
            'The owner type "team" is not declared; the declared types are: user, organization, application.' => static fn () => $types->check(new TokenOwner('team', 'a'), []),
            'The owner type "team" is not declared; the declared types are: user, organization, application' => static fn (): ?array => $types->scopes('team'),
            'An owner type is a lowercase letter followed by up to 31 lowercase letters, digits or "_"; "Org" is not.' => static fn (): OwnerTypes => new OwnerTypes(['Org' => null]),
        ] as $message => $call) {
            try {
                $call();
                self::fail($message);
            } catch (InvalidTokenValue $invalidTokenValue) {
                self::assertStringStartsWith($message, $invalidTokenValue->getMessage());
            }
        }
    }

    public function testATokenActsForATypedOwnerWithinItsScopes(): void
    {
        $tokens = $this->tokens();
        $acme = new TokenOwner('organization', 'acme');
        $issued = $tokens->create($acme, 'Export', ['billing']);

        self::assertSame(['organization', 'acme'], [$issued->token->ownerType(), $issued->token->owner()]);
        self::assertTrue($issued->token->tokenOwner()->equals($acme));
        self::assertTrue($issued->token->belongsTo($acme));
        self::assertFalse($issued->token->belongsTo(TokenOwner::user('acme')));
        self::assertFalse($issued->token->belongsTo(new TokenOwner('organization', 'other')));
        self::assertSame($issued->token->id(), $tokens->verify($issued->plainText)->id());
        self::assertSame('user', $tokens->create('ada', 'Mine', [])->token->ownerType());

        foreach ([
            static fn (): IssuedToken => $tokens->create($acme, 'Write', ['projects:write']),
            static fn (): IssuedToken => $tokens->create(new TokenOwner('team', 'a'), 'Team', []),
        ] as $call) {
            try {
                $call();
                self::fail('The token was created.');
            } catch (InvalidTokenValue) {
                self::addToAssertionCount(1);
            }
        }

        $this->expectException(UnknownScope::class);
        $tokens->create($acme, 'Unknown', ['admin']);
    }

    public function testATokenIsFoundAndRevokedOnlyForItsOwner(): void
    {
        $tokens = $this->tokens();
        $acme = new TokenOwner('organization', 'acme');
        $organization = $tokens->create($acme, 'Org', [])->token;
        $member = $tokens->create('acme', 'Member', [])->token;

        self::assertSame([$organization->id()], array_map(static fn (ApiToken $token): string => $token->id(), $tokens->find($acme)));
        self::assertSame([$member->id()], array_map(static fn (ApiToken $token): string => $token->id(), $tokens->find('acme')));
        self::assertSame($organization->id(), $tokens->get($organization->id(), $acme)->id());
        self::assertSame($member->id(), $tokens->get($member->id(), 'acme')->id());

        foreach ([[$organization->id(), 'acme'], [$member->id(), $acme], [$organization->id(), new TokenOwner('application', 'acme')]] as [$id, $owner]) {
            try {
                $tokens->revoke($id, $owner);
                self::fail('Another owner revoked the token.');
            } catch (TokenNotFound) {
                self::addToAssertionCount(1);
            }
        }

        self::assertTrue($tokens->revoke($organization->id(), $acme)->isRevoked());
    }

    public function testEveryActiveTokenIsRevokedWithoutADispatcher(): void
    {
        $repository = new DetachedRepository();
        $tokens = $this->tokens($repository);
        $acme = new TokenOwner('organization', 'acme');
        $token = $tokens->create($acme, 'One', [])->token;

        self::assertSame(1, $tokens->revokeAll($acme));
        self::assertTrue($repository->get($token->id())?->isRevoked());
    }

    public function testEveryActiveTokenOfAnOwnerIsRevoked(): void
    {
        $repository = new DetachedRepository();
        $events = new RecordingDispatcher();
        $tokens = $this->tokens($repository, $events);
        $acme = new TokenOwner('organization', 'acme');
        $first = $tokens->create($acme, 'One', [])->token;
        $second = $tokens->create($acme, 'Two', [])->token;
        $already = $tokens->create($acme, 'Revoked', [])->token;
        $tokens->revoke($already->id());
        $member = $tokens->create('acme', 'Member', [])->token;
        $events->clear();

        self::assertSame(2, $tokens->revokeAll($acme));
        self::assertTrue($repository->get($first->id())?->isRevoked());
        self::assertTrue($repository->get($second->id())?->isRevoked());
        self::assertFalse($repository->get($member->id())?->isRevoked());
        self::assertEqualsCanonicalizing([new TokenRevoked($first->id()), new TokenRevoked($second->id())], $events->events);

        $events->clear();
        self::assertSame(0, $tokens->revokeAll($acme));
        self::assertSame([], $events->events);
        self::assertSame(1, $tokens->revokeAll('acme'));
    }

    public function testAnActiveTokenIsRevokedBehindAnyNumberOfOthers(): void
    {
        $repository = new DetachedRepository();
        $clock = new MockClock(Tokens::NOW);
        $tokens = Tokens::service($repository, $clock);
        $ids = [];

        for ($i = 0; $i <= ApiTokens::REVOKE_ALL_BATCH; ++$i) {
            $ids[] = $tokens->create('alice', 'Old', [])->token->id();
        }

        self::assertSame(ApiTokens::REVOKE_ALL_BATCH + 1, $tokens->revokeAll('alice'));
        self::assertSame([], array_filter($ids, static fn (string $id): bool => true !== $repository->get($id)?->isRevoked()));
    }

    public function testRevokingWithoutAnActiveTokenSavesNothing(): void
    {
        $repository = $this->createMock(ApiTokenRepository::class);
        $repository->method('active')->willReturn([]);
        $repository->expects(self::never())->method('save');

        self::assertSame(0, Tokens::service($repository)->revokeAll('alice'));
    }

    public function testTheListingNeverLeavesAnActiveTokenOut(): void
    {
        $clock = new MockClock(Tokens::NOW);
        $tokens = Tokens::service(new DetachedRepository(), $clock);
        $tokens->create('alice', 'Oldest, revoked', []);
        $tokens->revokeAll('alice');

        $clock->sleep(1);
        $tokens->create('alice', 'Old', []);
        $names = static fn (TokenListing $listing): array => [array_map(static fn (ApiToken $token): string => $token->name(), $listing->tokens), $listing->partial];

        foreach (['One', 'Two', 'Three'] as $name) {
            $clock->sleep(1);
            $tokens->revoke($tokens->create('alice', $name, [])->token->id());
        }

        self::assertSame([['Three', 'Two', 'One', 'Old', 'Oldest, revoked'], false], $names($tokens->listing('alice', 5)));
        self::assertSame([['Three', 'Two', 'One', 'Old'], true], $names($tokens->listing('alice', 4)));
        self::assertSame([['Three', 'Two', 'Old'], true], $names($tokens->listing('alice', 3)));
        self::assertSame([['Old'], true], $names($tokens->listing('alice', 1)));

        $clock->sleep(1);
        $tokens->create('alice', 'New', []);
        self::assertSame([['New', 'Old'], true], $names($tokens->listing('alice', 1)), 'every active token, past the limit');
        self::assertSame([['New', 'Three', 'Two', 'Old'], true], $names($tokens->listing('alice', 4)), 'no active token twice');

        foreach (['Four', 'Five'] as $name) {
            $clock->sleep(1);
            $tokens->revoke($tokens->create('alice', $name, [])->token->id());
        }

        self::assertSame([['New', 'Old'], true], $names($tokens->listing('alice', 1)), 'nor an ended one past the limit');
        self::assertSame([[], false], $names($tokens->listing('bob', 1)));
    }

    public function testTheListingHoldsAHundredTokensByDefault(): void
    {
        $tokens = Tokens::service(new DetachedRepository());

        for ($i = 0; $i < 101; ++$i) {
            $tokens->revoke($tokens->create('alice', 'Ended', [])->token->id());
        }

        self::assertCount(100, $tokens->listing('alice')->tokens);
    }

    public function testAMemberNamedByAnAddressGetsNoNewToken(): void
    {
        $repository = new DetachedRepository();
        $tokens = $this->tokens($repository);
        $repository->save(ApiToken::issue('AAAAAAAAAAAA', TokenOwner::user('alice@example.com'), 'Before', [], str_repeat('f', 64), new DateTimeImmutable(Tokens::NOW), new DateTimeImmutable('2026-12-08 10:00:00 UTC')));

        foreach ([
            static fn (): mixed => $tokens->create('alice@example.com', 'Deploy', []),
            static fn (): mixed => $tokens->rotate('AAAAAAAAAAAA'),
        ] as $call) {
            try {
                $call();
                self::fail('A token was created.');
            } catch (InvalidTokenValue $invalidTokenValue) {
                self::assertSame('A token belongs to a member by a stable identifier, never an e-mail address: name a CurrentMember service that gives one in phil_api_keys.current_member.', $invalidTokenValue->getMessage());
            }
        }

        self::assertCount(1, $tokens->find('alice@example.com'));
        self::assertSame(1, $tokens->revokeAll('alice@example.com'), 'the tokens issued before stay revocable');
        self::assertSame('contact@acme', $tokens->create(new TokenOwner('organization', 'contact@acme'), 'Export', [])->token->owner());
    }

    public function testARotationGivesNoScopeTheConfigurationTookBack(): void
    {
        $repository = new DetachedRepository();
        $acme = new TokenOwner('organization', 'acme');
        $id = $this->tokens($repository)->create($acme, 'Export', ['billing'])->token->id();
        $narrowed = Tokens::service($repository, owners: new OwnerTypes(['organization' => ['projects:read']]));
        $undeclared = new ApiTokens($repository, new TokenFormat('test'), new TokenHasher(Tokens::KEY), new ScopeCatalogue([]), new MockClock(Tokens::NOW), owners: new OwnerTypes(['organization' => null]));

        foreach ([
            'A token of the owner type "organization" does not hold the scope "billing".' => $narrowed,
            'The token holds a scope that is no longer declared: create another one.' => $undeclared,
        ] as $message => $tokens) {
            try {
                $tokens->rotate($id, $acme);
                self::fail('The scope was given again.');
            } catch (InvalidTokenValue $invalidTokenValue) {
                self::assertSame($message, $invalidTokenValue->getMessage());
            }
        }

        self::assertCount(1, $narrowed->find($acme));
        self::assertFalse($repository->get($id)?->isRevoked());
    }

    public function testARotatedTokenKeepsItsOwner(): void
    {
        $tokens = $this->tokens();
        $acme = new TokenOwner('organization', 'acme');
        $token = $tokens->create($acme, 'Export', ['billing'], new DateTimeImmutable('2026-12-08 10:00:00 UTC'))->token;

        $successor = $tokens->rotate($token->id(), $acme)->token;

        self::assertTrue($successor->belongsTo($acme));
        self::assertSame(['billing'], $successor->scopes());
        self::assertTrue($token->isRevoked());
    }

    private function tokens(?DetachedRepository $repository = null, ?RecordingDispatcher $events = null): ApiTokens
    {
        return Tokens::service($repository, events: $events, owners: new OwnerTypes(['organization' => ['billing'], 'application' => null]));
    }
}
