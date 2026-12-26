<!-- phil-dev source-sha256=29db2e8c7efdd4c64afe49aa56714792550b09c38474476c376e34c9f108224a -->
# Utilisation

## Déclarer un module

Dans la configuration, comme à la page [Configuration](configuration.md), ou en service de la classe
`Phil\Spaces\ModuleDefinition` :

```yaml
# config/services.yaml
services:
    app.module.meetings:
        class: Phil\Spaces\ModuleDefinition
        factory: ['Phil\GroupsBundle\Application\GroupModules', 'meetings']
        tags: ['phil_spaces.module']
```

L'étiquette peut être omise avec l'autoconfiguration.

## Activer un module

Le service `Phil\Spaces\Spaces` est celui de la librairie, sur le magasin du bundle :

```php
use Phil\Spaces\SpaceRef;

$space = new SpaceRef('group', $groupId);
$spaces->enable($space, 'forum', ['posts_per_page' => 50]);
$spaces->view($space)->isActive('forum'); // true
```

Un espace est lu une fois par requête, peu importe le nombre d'onglets, de réglages et de permissions que la page
demande.

## Demander une permission

```php
$this->denyAccessUnlessGranted('forum.post', new SpaceRef('group', $groupId));
```

```twig
{% if is_granted('forum.post', space_ref('group', group.id)) %}…{% endif %}
```

La réponse est oui quand le module est actif dans l'espace et que la personne y a un des rôles auxquels l'espace donne
la permission. Un module désactivé refuse ses permissions à tout le monde, y compris aux personnes qui gèrent l'espace.

Pour quelqu'un d'autre que la personne connectée, le destinataire d'un message par exemple, appelez
`SpaceAccess::allows($user, 'forum.post', $space)`.

## Les pages

| Page | Adresse sous votre préfixe |
|---|---|
| Les modules, et l'ordre des onglets | `/{kind}/{id}/modules` |
| Les réglages d'un module | `/{kind}/{id}/modules/{module}/settings` |
| Les rôles qui ont ses permissions | `/{kind}/{id}/modules/{module}/permissions` |

Elles sont pour les rôles que nomme `managerRoles()`. Toute autre personne est refusée, sans apprendre si l'espace
existe. Pour laisser entrer votre équipe partout, ajoutez un voteur qui accorde `PHIL_SPACES_MANAGE` ; un seul
voteur qui accorde suffit avec la stratégie `affirmative`, celle de Symfony par défaut, pas avec `unanimous`.

Quand deux personnes changent le même espace, la seconde est avertie et rien n'est enregistré. Les permissions
d'un module s'enregistrent une par une : un changement fait en plein milieu garde celles qui le sont déjà, et la page le
montre. Aux pages des réglages et
des permissions, ce que la seconde a entré reste sur la page. L'enregistrer de nouveau remplace ce que la première y a
changé, que la page ne montre pas : rouvrez la page pour le voir d'abord.

Un formulaire que PHP a coupé, au-delà de `max_input_vars` champs, est refusé en entier : augmentez ce réglage quand un
module a beaucoup de permissions et un espace beaucoup de rôles.

Un réglage enregistré à sa valeur par défaut n'est pas gardé : l'espace suit la valeur par défaut si le module la change
plus tard. Il en va de même des rôles d'une permission.

## Vos mots

Les libellés des modules, des onglets et des rôles peuvent être des clés de traduction. Les noms à l'intérieur d'un
module ont leurs propres clés, dans le même domaine :

| Texte | Clé |
|---|---|
| Un réglage | `spaces.forum.setting.posts_per_page` |
| Un choix d'un réglage | `spaces.forum.choice.sort.newest` |
| Une permission | `spaces.forum.permission.post` |

Sans traduction, la page montre le nom lui-même : « Posts per page ».

## Les onglets

```twig
{{ include('@PhilSpaces/tabs.html.twig', {view: space_view('group', group.id), parameters: {slug: group.slug}, current: 'forum'}) }}
```

`parameters` va à la route de chaque onglet. Le gabarit montre les onglets des modules actifs à quiconque voit la page :
c'est votre page qui décide de qui il s'agit. Ses libellés sont traduits dans le domaine `messages` ; donnez `domain`
pour un autre.

## Un espace supprimé

Oubliez ses choix quand vous supprimez l'espace, ici sur un événement de votre application. phil/groups-bundle le fait
déjà pour ses groupes.

```php
use App\Event\CourseDeleted;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class ForgetCourseSpace
{
    public function __construct(private Spaces $spaces)
    {
    }

    public function __invoke(CourseDeleted $event): void
    {
        $this->spaces->forget(new SpaceRef('course', $event->courseId));
    }
}
```

## Données personnelles

La table contient des identifiants d'espaces et leurs choix, jamais qui les a faits : le bundle n'a donc rien à exporter
ni à effacer pour une personne. Si une de vos sortes d'espace est la page d'une personne, oubliez l'espace quand vous
effacez le compte. Un réglage de texte contient ce qu'y écrit la personne qui gère l'espace.
