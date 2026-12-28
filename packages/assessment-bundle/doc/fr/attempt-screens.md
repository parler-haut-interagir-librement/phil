<!-- phil-dev source-sha256=ddc13168f207024f1207ae99b05522794b0f5f90aa17870980049a479b1e59f3 -->
# Écrans de tentative

## Les pages

| Route | Chemin | Qui | Quoi |
|---|---|---|---|
| `phil_assessment_show` | `GET /{assessment}` | `phil_assessment.take` | L'évaluation, ses limites, les tentatives de la personne et le bouton qui en démarre ou en reprend une |
| `phil_assessment_start` | `POST /{assessment}/start` | `phil_assessment.take` | Démarre une tentative, ou reprend celle qui est ouverte, dans les tentatives permises |
| `phil_assessment_attempt` | `GET /attempt/{id}` | `phil_assessment.answer` | La tentative, toutes les questions sur une page |
| `phil_assessment_answer` | `POST /attempt/{id}` | `phil_assessment.answer` | Enregistre les réponses, en vérifie une en mode interactif, ou envoie la tentative |
| `phil_assessment_result` | `GET /attempt/{id}/result` | `phil_assessment.view_results` | Le résultat : pourquoi elle a pris fin, le total, la réussite, chaque note expliquée, la rétroaction et les réponses attendues |

Les chemins sont sous le préfixe que l'application donne aux routes. Une évaluation nommée `admin`, `attempt` ou
`grading` serait masquée par les pages du même nom.

## Répondre

La page de la tentative est un seul formulaire, qui fonctionne sans JavaScript. Ses boutons disent quoi faire des
réponses :

- **Enregistrer mes réponses** enregistre chaque réponse donnée, en mode différé ;
- **Vérifier cette réponse**, à côté de chaque question en mode interactif, enregistre cette réponse comme l'essai
  suivant et montre son crédit ;
- **Envoyer la tentative** enregistre les réponses données — en mode interactif, celles qui ont changé depuis leur
  dernier essai — et met fin à la tentative.

Une réponse vidée avant l'enregistrement ou l'envoi retire celle qui était enregistrée : un champ vidé, des choix tous
décochés. Un essai déjà fait en mode interactif reste, et une réponse vide n'est jamais vérifiée. Une question que la page
n'a pas envoyée, dont la position n'est ni dans `answers` ni dans les champs cachés `shown[]`, garde sa réponse. Une réponse que la question ne peut pas lire est signalée à côté d'elle, dans un
paragraphe `role="alert"`, la question marquée `aria-invalid`, et les autres réponses sont gardées ; la page répond 422.
Un choix unique qui tire ses choix montre à la tentative son tirage, et refuse un choix que la tentative n'a pas vu comme
il refuse un choix inconnu.
Un formulaire dont le jeton CSRF n'est pas celui du bundle est refusé avec un 403. Dans la notation selon la certitude,
chaque question demande à la personne à quel point elle est sûre.

## L'échéance et la minuterie

L'échéance est celle du serveur : le début plus la limite de temps plus le temps supplémentaire de la personne. La page
dit le temps restant et l'heure à laquelle elle se termine, comme le serveur les a calculés. Chaque réponse est vérifiée
selon l'échéance et son délai de grâce ; une tentative lue après eux est fermée à l'échéance, comme hors délai, et les
réponses enregistrées avant sont notées.

Le contrôleur Stimulus `phil--assessment-bundle--timer` décompte le temps là où il est montré, dans un élément `time`
qui n'est pas une région dynamique, afin qu'un lecteur d'écran ne soit pas interrompu chaque seconde. Il annonce le temps
à voix haute par un paragraphe `role="status"` visuellement caché seulement à 10, 5 et 1 minutes restantes et quand le
temps s'écoule, dans la langue de la page, puis envoie la tentative ; le serveur la fermerait de toute façon.

## Le gabarit

Chaque page du bundle étend un même gabarit : par défaut `@PhilAssessment/layout.html.twig`, une page HTML entière dans
la langue de la requête avec la fenêtre d'un téléphone, qui ne charge aucun script ni aucune feuille de style d'un
tiers. Une application nomme le sien dans `phil_assessment.layout` ; ce gabarit définit les blocs `title` et `content`,
et charge la feuille de style du kit PHIL UX et le contrôleur Stimulus de la minuterie depuis son AssetMapper :

```twig
{# templates/assessment/layout.html.twig #}
{% extends 'base.html.twig' %}

{% block title %}{% endblock %}
{% block body %}{% block content %}{% endblock %}{% endblock %}
```

## Accessibilité

Chaque question est un `fieldset` dont la `legend` est son énoncé, avec ses points et ses essais dans un paragraphe qui
la décrit. Chaque contrôle a une étiquette : les choix sont des boutons radio ou des cases à cocher, une question
d'appariement un `select` par prémisse, une question d'ordre un `select` par rang, les trous d'un texte des champs
nommés par leur numéro, une dissertation un `textarea`. L'ordre de la page est l'ordre de la tentative ; les boutons
sont de vrais boutons, atteints au clavier dans cet ordre. La rétroaction est un avis `role="status"`. La mise en page
emploie les classes du kit PHIL UX — `isStack`, `isCluster`, `isCard`, `isBadge`, `isVisuallyHidden` — et son
`data-slot="alert"`, et tient à 375 pixels, sans tableau sur la page de la tentative.

## Ce qui atteint le navigateur

Les écrans sont construits par `AttemptPresenter` à partir de ce que chaque question montre : ses options, jamais ses
réponses attendues. Les cibles d'une question d'appariement et les éléments d'une question d'ordre viennent dans l'ordre
de l'identifiant de la tentative, et une question d'ordre jamais dans son bon ordre. La rétroaction d'une question et ses
réponses attendues n'atteignent la page qu'une fois sa réponse définitive : la tentative terminée, ou, en mode
interactif, ses essais épuisés ou un essai ayant obtenu tous les points. Les consignes d'une dissertation ne sont
montrées qu'à ses correcteurs.
