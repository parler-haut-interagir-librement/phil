<!-- phil-dev source-sha256=86471794465cdbf2d6b0c44f76476c9cf8541c70e90495ac874b04aabd21a83b -->
# Gabarits

Le bundle fournit deux gabarits Twig et leurs messages anglais et français, dans le domaine `phil_groups`. Ses
propres [pages](pages.md) les rendent ; une application qui désactive les pages les rend depuis ses propres
contrôleurs, qui décident qui voit quoi par `GroupPages`, et met ses propres formulaires, avec leurs jetons CSRF, dans
les blocs que les gabarits laissent vides. TwigBundle trouve les gabarits sous `@PhilGroups`.

## La page d'un groupe

```php
$page = $pages->page($slug, $member);

return $this->render('@PhilGroups/group.html.twig', [
    'page' => $page,
    'members' => $page->contentVisible ? $pages->members($page->group->id(), $member) : [],
    'requests' => null === $member ? [] : $pages->requests($page->group->id(), $member),
    'names' => $names->of(...),
]);
```

| Variable | Contenu |
|---|---|
| `page` | La `GroupPage`. Obligatoire. |
| `members` | Les membres actifs de `GroupPages::members()` ; aucun par défaut. |
| `requests` | Les demandes de `GroupPages::requests()`, montrées seulement à qui gère les membres ; aucune par défaut. |
| `names` | Les noms montrés pour les identifiants de membres ; l'identifiant en leur absence. |
| `tab_parameters` | Les paramètres de route des onglets des modules ; `{slug: group.slug}` par défaut. |
| `layout` | Une mise en page qui définit les blocs `title` et `content` ; `@PhilGroups/layout.html.twig` par défaut. |

La page montre le nom, la visibilité, la façon d'adhérer, le nombre de membres, le rôle de la personne ou son statut en
attente, puis — quand le contenu se montre — la description, les onglets des modules actifs, les membres et les
demandes. Une personne de l'extérieur d'un groupe privé voit la carte et une ligne qui dit que seuls les membres voient
le contenu.

Le bloc `actions`, sous le statut, reçoit les formulaires pour adhérer, demander, accepter une invitation ou quitter :
`GroupPage::canJoin()` dit s'il faut offrir l'adhésion. Le bloc `request_actions`, dans chaque demande, reçoit le
formulaire qui l'approuve. Le `page.html.twig` du bundle remplit les deux.

```twig
{% extends '@PhilGroups/group.html.twig' %}

{% block actions %}
    {% if page.canJoin %}
        <form method="post" action="{{ path('group_join', {slug: page.group.slug}) }}">
            <input type="hidden" name="_token" value="{{ csrf_token('group-join') }}">
            <button>{{ 'Join'|trans }}</button>
        </form>
    {% endif %}
{% endblock %}
```

## Le répertoire

```php
return $this->render('@PhilGroups/directory.html.twig', [
    'groups' => $pages->directory(51, $offset),
    'next_url' => $hasNext ? $this->generateUrl('groups', ['page' => $page + 1]) : null,
]);
```

| Variable | Contenu |
|---|---|
| `groups` | Les groupes de `GroupPages::directory()`. Obligatoire. |
| `group_route` | La route de la page d'un groupe, avec `slug` ; `phil_groups_group` par défaut. |
| `previous_url`, `next_url` | Les adresses des pages précédente et suivante ; un lien pour chacune qui n'est pas nulle. |
| `create_url` | L'adresse du formulaire qui crée un groupe ; un lien quand elle n'est pas nulle. |
| `layout` | Une mise en page qui définit les blocs `title` et `content` ; `@PhilGroups/layout.html.twig` par défaut. |

## Messages

L'application remplace un message dans son propre `translations/phil_groups+intl-icu.<locale>.php`, et un gabarit dans
`templates/bundles/PhilGroupsBundle/`. L'étiquette d'un onglet de module se traduit dans le domaine par défaut, telle
que `phil/spaces` la donne.

## La feuille de style

La mise en page du bundle n'a aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu
stricte. Elle charge `bundles/philgroups/groups.css`, que `bin/console assets:install` publie et qu'AssetMapper sert
aussi, et suit le thème clair ou sombre de la personne. Une mise en page de l'application peut charger la même feuille :
ses règles s'appliquent dans un élément de la classe `phil-groups`.
