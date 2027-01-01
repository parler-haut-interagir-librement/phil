<!-- phil-dev source-sha256=1a1af9bbdb530c31486e4269c06fbb4ead4a59b4fa89729ada176dbe584287e8 -->
# Gabarits

Le bundle fournit trois gabarits Twig et leurs messages en anglais et en français, dans le domaine `phil_ideas`. Il n'a
ni route ni contrôleur : l'application affiche les gabarits depuis ses propres contrôleurs, qui lisent `IdeaPages`,
`Ideas` et `Statuses`, et met ses propres formulaires, avec leurs jetons CSRF, dans les blocs que les gabarits laissent
vides. TwigBundle trouve les gabarits sous `@PhilIdeas`.

## Les idées d'un tableau

```php
$ideas = $pages->list('product', $sort, null, 31, $offset);

return $this->render('@PhilIdeas/ideas.html.twig', [
    'board' => 'Product ideas',
    'ideas' => $ideas,
    'sort' => $sort,
    'sort_urls' => $sortUrls, // 'hot' => '/ideas?sort=hot', ...
    'supported' => null === $member ? [] : $supports->supportedAmong($member, array_map(fn (Idea $idea): string => $idea->id(), $ideas)),
    'idea_urls' => $ideaUrls, // idea id => address of its page
    'support_url' => $supportUrls, // idea id => address of the support form
    'token' => $csrf->getToken('support')->getValue(),
]);
```

| Variable | Contenu |
|---|---|
| `board` | Le titre du tableau. Obligatoire. |
| `ideas` | Les idées de `IdeaPages::list()` ou de `IdeaPages::roadmap()`. Obligatoire. |
| `sort` | L'`IdeaSort` de la liste. Obligatoire. |
| `sort_urls` | L'adresse de chaque ordre, par la valeur de son `IdeaSort` ; l'ordre courant s'affiche sans lien. Aucune par défaut. |
| `status_urls` | L'adresse de la liste limitée à chaque statut, par la valeur de son `IdeaStatus` ; aucune par défaut. |
| `status` | L'`IdeaStatus` auquel la liste est limitée, qui s'affiche sans lien ; aucun par défaut. |
| `idea_urls` | L'adresse de la page de chaque idée, par identifiant ; le titre sans lien pour une idée laissée de côté. |
| `names` | Les noms affichés pour les identifiants de membres ; l'identifiant quand il manque. |
| `supported` | Les identifiants des idées que le membre appuie ; aucun par défaut. |
| `support_url` | L'adresse du formulaire d'appui de chaque idée, par identifiant ; le compte seul pour une idée laissée de côté. |
| `token` | Le jeton CSRF des formulaires d'appui, avec `support_url`. |
| `previous_url`, `next_url` | Les adresses des pages précédente et suivante ; un lien pour chacune qui n'est pas nulle. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilIdeas/layout.html.twig` par défaut. |

Chaque idée montre ses appuis, son titre, son statut, si elle a reçu une réponse, son auteur et sa date. Le bloc
`submit_idea`, au-dessus des ordres, est l'endroit où l'application met son lien ou son formulaire pour soumettre une
idée.

## La page d'une idée

```php
$idea = $ideas->show($id); // the canonical idea when $id was merged

return $this->render('@PhilIdeas/idea.html.twig', [
    'idea' => $idea,
    'updates' => $statuses->history($idea->id()),
    'merged_from' => $idea->id() === $id ? null : $asked->title(),
]);
```

| Variable | Contenu |
|---|---|
| `idea` | L'`Idea`. Obligatoire. |
| `updates` | Ses changements de statut et ses réponses, de `Statuses::history()` ; aucun par défaut. |
| `merged_from` | Le titre de l'idée demandée, quand elle a été fusionnée dans celle-ci ; un avis le dit. |
| `supported`, `support_url`, `token` | Comme sur le tableau, pour cette seule idée ; sans `support_url`, le compte s'affiche seul. |
| `names` | Les noms affichés pour les identifiants de membres ; l'identifiant quand il manque. |
| `board_url` | L'adresse du tableau, pour le retour ; aucune par défaut. |
| `layout` | Comme sur le tableau. |

La page montre le statut, l'auteur, la date et si l'idée a été modifiée ; le bouton d'appui ; le texte ; la réponse
officielle avec qui l'a donnée et quand, ou, tant qu'aucune n'est donnée, l'avis que l'idée a atteint le seuil ; puis
l'historique. Le texte s'affiche en texte brut, ses lignes gardées, tant que l'application ne remplace pas le bloc
`idea_body` par son propre rendu Markdown. Ses formulaires vont dans `idea_actions` — modifier, changer le statut,
fusionner — et `comments`.

## Le bouton d'appui

```twig
{{ include('@PhilIdeas/support.html.twig', {idea: idea, supported: supported, action: path('idea_support', {id: idea.id}), token: token}) }}
```

Un simple formulaire dont le bouton porte `aria-pressed` et un nom accessible : il fonctionne sans JavaScript, et un
contrôleur Stimulus peut l'envoyer en arrière-plan et basculer `aria-pressed`. Son nom commence par le compte affiché,
puis dit ce que fait le bouton et nomme l'idée. Un contrôleur qui change le compte change aussi le nom. Une idée qui
n'est plus considérée — faite, refusée, fusionnée — ne prend plus d'appui, donc son compte s'affiche sans bouton.

## Changer les pages

Remplacez un gabarit dans `templates/bundles/PhilIdeasBundle/`, ou étendez-le et remplissez ses blocs. Passez `layout`
pour mettre la page dans celle de l'application.

## La feuille de style

La mise en page du bundle n'a aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu
stricte. Elle charge `bundles/philideas/ideas.css`, que `bin/console assets:install` publie et qu'AssetMapper sert
aussi, et suit le thème clair ou sombre de la personne. Une mise en page de l'application peut charger la même feuille :
ses règles s'appliquent dans un élément de la classe `phil-ideas`.
