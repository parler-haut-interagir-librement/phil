<!-- phil-dev source-sha256=adf12b4660a8b660a529e0313d02d7fec26207c07e8ea54c3837772accbcffa6 -->
# Installation

```sh
composer require phil/content-access-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php`, à moins que Symfony Flex ne l'ait fait :

```php
Phil\ContentAccessBundle\PhilContentAccessBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente avec FrameworkBundle,
dont le service `clock` est lu par les décisions, et phil/content-access. SecurityBundle donne le visiteur connecté ;
sans lui, chaque visiteur est un visiteur anonyme. TwigBundle enregistre les fonctions Twig, et la Console la commande.

## Un premier contenu protégé

Un contenu de l'application implémente `ProtectedContent` et donne sa politique, stockée sous sa forme JSON :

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

Une entité lit d'ordinaire sa politique une seule fois, dans un dépôt ou un écouteur de Doctrine, par le service
`AccessPolicyReader`, qui connaît chaque type de condition de l'application.

Une source de droits implémente `Phil\ContentAccess\Entitlement\Entitlements` ; l'autoconfiguration l'étiquette, et le
bundle la lit :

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

Le contrôleur interroge le *voter*, et le gabarit produit le rendu de ce que la décision laisse passer — voyez
[Utilisation](usage.md).

## L'identifiant d'une personne

Le visiteur est connu par l'identifiant que Symfony Security donne à l'utilisateur. Un droit n'est jamais indexé par une
adresse de courriel : une application dont les utilisateurs se connectent par adresse de courriel implémente
`AccessSubject` sur sa classe d'utilisateur, et donne leur identifiant stable, ainsi que le domaine de leur adresse de
courriel une fois vérifiée :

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
