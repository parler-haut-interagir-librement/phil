<!-- phil-dev source-sha256=9fdf31e768229fd19475671c22298ae51cb28c435541d325db2a1330373f02a5 -->
# Protection des pages

`phil/page-protection` protège une page par geste — modifier, déplacer, supprimer, créer — à un niveau du catalogue de
l'application, avec un motif et une fin, et en tient le journal. Avec `page_protection.enabled`, le bundle place ces
protections devant la politique de l'application : `ProtectedWikiPolicy` décore la politique, et une protection qui
arrête le membre refuse avant que la politique soit consultée.

```bash
composer require phil/page-protection
```

```yaml
# config/packages/phil_wiki.yaml
phil_wiki:
    page_protection:
        enabled: true
        viewers: App\Wiki\CourseViewers
```

L'application enregistre le `ProtectionDecider` de `phil/page-protection`, avec son magasin et son catalogue de
niveaux, et le service `Protections` par lequel ses modérateurs protègent.

## Ce que passe chaque action

| Action du wiki | Geste | Sujet |
|---|---|---|
| `Edit`, `EditProtected` | `Gesture::Edit` | L'identifiant de la page |
| `Move` | `Gesture::Move` | L'identifiant de la page |
| `Delete` | `Gesture::Delete` | L'identifiant de la page |
| `Create` | `Gesture::Create` | `ProtectedWikiPolicy::titleSubject($wiki, $slug)`, un titre gardé de la création |
| `Read`, `Protect` | — | La seule politique de l'application |

```php
use Phil\PageProtection\Gesture;
use Phil\WikiBundle\Integration\PageProtection\ProtectedWikiPolicy;

$protections->protect($page->id(), Gesture::Edit, 'sysop', 'Edit war', $moderator, until: new DateTimeImmutable('+3 days'));
$protections->protect(ProtectedWikiPolicy::titleSubject('course-12', 'exam-answers'), Gesture::Create, 'sysop', 'Never again', $moderator);
```

Chaque modification passe la protection, enregistrements automatiques et restaurations compris, puisqu'ils demandent
`Edit` à la politique. Un renommage qui change le slug passe aussi la protection du nouveau titre, puisqu'il demande
`Create` à la politique. Le wiki n'inclut aucune page dans une autre : aucune protection ne cascade.

`Pages::protect()` garde son propre indicateur, que la politique lit pour `EditProtected` : les deux vivent côte à côte,
et une application qui passe à `phil/page-protection` cesse de l'appeler.

## Les membres

Une protection juge un `Viewer` de `phil/content-access`. `MemberViewers`, par défaut, donne à un membre son seul
identifiant, et à un visiteur un lecteur anonyme : un niveau qui lit un niveau de confiance ou une adhésion fonctionne
avec lui, un niveau qui demande un rôle a besoin des lecteurs de l'application.

```php
use Phil\ContentAccess\Viewer;
use Phil\WikiBundle\Integration\PageProtection\WikiViewersInterface;

final readonly class CourseViewers implements WikiViewersInterface
{
    public function viewerOf(?string $member): Viewer
    {
        return null === $member ? Viewer::anonymous() : Viewer::member($member, $this->roles->of($member));
    }
}
```

## L'afficher

Le gabarit de la page prend la décision du lecteur, de `ProtectionDecider::decide()`, dans sa variable `protection`, et
dit si la page est protégée, si le lecteur peut la modifier, pourquoi et jusqu'à quand ; voir [Gabarits](templates.md).
