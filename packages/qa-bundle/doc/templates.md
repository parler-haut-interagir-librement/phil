# Templates

The bundle ships two Twig templates and their English and French messages, in the `phil_qa` domain. It has no route
and no controller: the application renders the templates from its own controllers, which check who takes part through
its `QaPolicyInterface`, and puts its own forms, with their CSRF tokens, in the blocks the templates leave empty.
TwigBundle finds the templates under `@PhilQa`.

## The questions of a section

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

| Variable | What it holds |
|---|---|
| `questions` | The questions from `QaPages::questions()`. Required. |
| `sort` | The `QuestionSort` of the listing. Required. |
| `section_title` | The title of the section; "Questions" by default. |
| `sort_urls` | The address of each order, by the value of its `QuestionSort`; the current one shows unlinked. None by default. |
| `question_route` | The route of a question's page, given `id`; `phil_qa_question` by default. |
| `names` | The names shown for member identifiers; the identifier when absent. |
| `previous_url`, `next_url` | The addresses of the previous and next pages; a link for each one not null. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilQa/layout.html.twig` by default. |

Each question shows its title, votes, answers, whether it is solved or closed, its author and its date. The `ask`
block, below the title, is where the application puts its link or form to ask.

## The page of a question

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

| Variable | What it holds |
|---|---|
| `page` | The `QuestionPage`. Required. |
| `sort` | The `AnswerSort` of the answers. Required. |
| `voted` | The posts the reader voted for, from `QaPages::votedBy()`; none by default. |
| `sort_urls` | The address of each order, by the value of its `AnswerSort`; none by default. |
| `question_route` | The route of the original question of a duplicate, given `id`; `phil_qa_question` by default. |
| `names` | The names shown for member identifiers; the identifier when absent. |
| `json_ld` | The `QAPage` from `QaPageJsonLd::encode()`, written raw in a script element of the `head` block. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilQa/layout.html.twig` by default. |

The page shows the question, then every answer, the accepted one first and marked, each with its votes, whether the
reader voted for it, its author, its date and whether it was edited. A closed question says why, and a duplicate links
its original. Each post has the anchor `question-<id>` or `answer-<id>`, the one `QaPageJsonLd` gives.

The bodies are in the application's format, so the template shows them as plain text, line breaks kept. The
application overrides three blocks, which read the post from the `post` variable:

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

`post_body` and `post_actions` render once for the question and once for each answer. `answer_form` renders only
while the question is open.

## Messages

The application overrides a message in its own `translations/phil_qa+intl-icu.<locale>.php`, and a template in
`templates/bundles/PhilQaBundle/`.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads `bundles/philqa/qa.css`,
which `bin/console assets:install` publishes and AssetMapper serves too, and follows the light or dark theme of the
reader. A layout of the application may load the same sheet: its rules apply inside an element of the class `phil-qa`.
