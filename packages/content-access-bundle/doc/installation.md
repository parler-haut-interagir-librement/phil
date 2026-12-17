# Installation

```sh
composer require phil/content-access-bundle
```

Then register the bundle in `config/bundles.php`, unless Symfony Flex did:

```php
Phil\ContentAccessBundle\PhilContentAccessBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, Symfony 8.2.2 or later with FrameworkBundle, whose `clock` service the decisions
read, and phil/content-access. SecurityBundle gives the viewer signed in; without it, every viewer is an anonymous
visitor. TwigBundle registers the Twig functions, and the Console the command.

## A first protected content

A content of the application implements `ProtectedContent` and gives its policy, stored in its JSON form:

```php
use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccess\Json\AccessPolicyReader;
use Phil\ContentAccessBundle\Application\Contract\ProtectedContent;

final class Episode implements ProtectedContent
{
    private ?AccessPolicy $policy = null;

    public function __construct(private string $policyJson, private AccessPolicyReader $reader)
    {
    }

    public function accessPolicy(): AccessPolicy
    {
        return $this->policy ??= $this->reader->fromJson($this->policyJson);
    }
}
```

An entity usually reads its policy once, in a repository or a Doctrine listener, through the `AccessPolicyReader`
service, which knows every condition type of the application.

A source of grants implements `Phil\ContentAccess\Entitlement\Entitlements`; autoconfiguration tags it, and the bundle
reads it:

```php
final readonly class EnrolmentEntitlements implements Entitlements
{
    public function __construct(private Enrolments $enrolments)
    {
    }

    public function grantsOf(string $subject): array
    {
        return array_map(
            static fn (Enrolment $enrolment): Grant => new Grant('course:'.$enrolment->course, $enrolment->since, $enrolment->until, 'enrolment'),
            $this->enrolments->of($subject),
        );
    }
}
```

The controller asks the voter, and the template renders what the decision lets through — see [Usage](usage.md).

## The identifier of a person

The viewer is known by the identifier Symfony Security gives the user. A grant is never keyed by an email address: an
application whose users sign in by email address implements `AccessSubject` on its user class, and gives their stable
identifier, and the domain of their email address once verified:

```php
use Phil\ContentAccessBundle\Infrastructure\Security\AccessSubject;

final class User implements UserInterface, AccessSubject
{
    public function accessId(): string
    {
        return $this->id->toRfc4122();
    }

    public function verifiedEmailDomain(): ?string
    {
        return $this->emailVerified ? substr($this->email, strrpos($this->email, '@') + 1) : null;
    }
}
```
