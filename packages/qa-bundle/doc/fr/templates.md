<!-- phil-dev source-sha256=0f82b9c8b602237a4424ebf106b2d93e922eda3924a46328349f6053f6b94a8f -->
# Gabarits

Le bundle fournit deux gabarits Twig et leurs messages anglais et français, dans le domaine `phil_qa`. Il n'a ni route
ni contrôleur : l'application rend les gabarits depuis ses propres contrôleurs, qui vérifient qui participe par sa
`QaPolicyInterface`, et met ses propres formulaires, avec leurs jetons CSRF, dans les blocs que les gabarits laissent
vides. TwigBundle trouve les gabarits sous `@PhilQa`.

## Les questions d'une section

```php
return $this->render('@PhilQa/questions.html.twig', [
    'questions' => $pages->questions($course->id, $sort, 31, $offset),
    'section_title' => $course->title,
    'sort' => $sort,
    'sort_urls' => array_column(array_map(
        fn (QuestionSort $other): array => [$other->value, $this->generateUrl('course_questions', ['sort' => $other->value])],
        QuestionSort::cases(),
    ), 1, 0),
    'names' => $names->of(...),
]);
```

| Variable | Contenu |
|---|---|
| `questions` | Les questions de `QaPages::questions()`. Obligatoire. |
| `sort` | Le `QuestionSort` de la liste. Obligatoire. |
| `section_title` | Le titre de la section ; « Questions » par défaut. |
| `sort_urls` | L'adresse de chaque ordre, par la valeur de son `QuestionSort` ; l'ordre courant se montre sans lien. Aucune par défaut. |
| `question_route` | La route de la page d'une question, avec `id` ; `phil_qa_question` par défaut. |
| `names` | Les noms montrés pour les identifiants de membres ; l'identifiant en leur absence. |
| `previous_url`, `next_url` | Les adresses des pages précédente et suivante ; un lien pour chacune qui n'est pas nulle. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilQa/layout.html.twig` par défaut. |

Chaque question montre son titre, ses votes, ses réponses, si elle est résolue ou fermée, son auteur et sa date. Le
bloc `ask`, sous le titre, reçoit le lien ou le formulaire de l'application pour poser une question.

## La page d'une question

```php
$page = $pages->page($id, $sort);

return $this->render('@PhilQa/question.html.twig', [
    'page' => $page,
    'voted' => null === $member ? [] : $pages->votedBy($member, $page),
    'sort' => $sort,
    'names' => $names->of(...),
    'json_ld' => QaPageJsonLd::encode(QaPageJsonLd::of($page, $names->of(...), $url)),
]);
```

| Variable | Contenu |
|---|---|
| `page` | La `QuestionPage`. Obligatoire. |
| `sort` | L'`AnswerSort` des réponses. Obligatoire. |
| `voted` | Les messages pour lesquels le lecteur a voté, de `QaPages::votedBy()` ; aucun par défaut. |
| `sort_urls` | L'adresse de chaque ordre, par la valeur de son `AnswerSort` ; aucune par défaut. |
| `question_route` | La route de la question d'origine d'un doublon, avec `id` ; `phil_qa_question` par défaut. |
| `names` | Les noms montrés pour les identifiants de membres ; l'identifiant en leur absence. |
| `json_ld` | La `QAPage` de `QaPageJsonLd::encode()`, écrite telle quelle dans un élément script du bloc `head`. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilQa/layout.html.twig` par défaut. |

La page montre la question, puis chaque réponse, l'acceptée d'abord et marquée, chacune avec ses votes, si le lecteur a
voté pour elle, son auteur, sa date et si elle a été modifiée. Une question fermée dit pourquoi, et un doublon mène à sa
question d'origine. Chaque message a l'ancre `question-<id>` ou `answer-<id>`, celle que donne `QaPageJsonLd`.

Les corps sont dans le format de l'application : le gabarit les montre donc en texte brut, sauts de ligne gardés.
L'application remplace trois blocs, qui lisent le message dans la variable `post` :

```twig
{% extends '@PhilQa/question.html.twig' %}

{% block post_body %}{{ post.body|markdown_to_html|sanitize_html }}{% endblock %}

{% block post_actions %}
    <form method="post" action="{{ path('qa_vote', {id: post.id}) }}">
        <input type="hidden" name="_token" value="{{ csrf_token('qa-vote') }}">
        <button>{{ 'Vote'|trans }}</button>
    </form>
{% endblock %}

{% block answer_form %}{{ form(answer_form) }}{% endblock %}
```

`post_body` et `post_actions` se rendent une fois pour la question et une fois pour chaque réponse. `answer_form` ne se
rend que tant que la question est ouverte.

## Messages

L'application remplace un message dans son propre `translations/phil_qa+intl-icu.<locale>.php`, et un gabarit dans
`templates/bundles/PhilQaBundle/`.

## La feuille de style

La mise en page du bundle n'a aucun style écrit dans la page, qui respecte donc une politique de sécurité du contenu
stricte. Elle charge `bundles/philqa/qa.css`, que `bin/console assets:install` publie et qu'AssetMapper sert aussi, et
suit le thème clair ou sombre de la personne. Une mise en page de l'application peut charger la même feuille : ses
règles s'appliquent dans un élément de la classe `phil-qa`.
