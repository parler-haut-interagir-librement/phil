<!-- phil-dev source-sha256=02898df4b4b40ce4348eebc79200536f0ab68aef669b1467dae3bb6ac295411a -->
# Configuration

```yaml
phil_assessment:
    connection: default
    grace_seconds: 10
    person: null
    pages: true
    layout: '@PhilAssessment/layout.html.twig'
    roles:
        take: null
        grader: ROLE_ASSESSMENT_GRADER
        manager: ROLE_ASSESSMENT_MANAGER
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `connection` | `default` | La connexion Doctrine des tables. |
| `grace_seconds` | `10` | Les secondes après l'échéance pendant lesquelles une réponse que le réseau a retardée est encore enregistrée, de 0 à 120. |
| `person` | `null` | Le service qui donne la personne connectée, un `CurrentPerson` ; l'utilisateur de Symfony Security si `null`. |
| `pages` | `true` | Si le bundle enregistre ses pages, avec Twig. |
| `layout` | `@PhilAssessment/layout.html.twig` | Le gabarit que les pages étendent, qui définit les blocs `title` et `content`. |
| `roles.take` | `null` | Le rôle dont une personne a besoin pour passer une évaluation ; toute personne connectée si `null`. |
| `roles.grader` | `ROLE_ASSESSMENT_GRADER` | Le rôle des correcteurs, qui notent les dissertations et voient chaque résultat. |
| `roles.manager` | `ROLE_ASSESSMENT_MANAGER` | Le rôle des gestionnaires de la banque. |

Les rôles sont vérifiés par le gestionnaire de décision d'accès de Symfony, de sorte que la hiérarchie des rôles de
l'application compte :

```yaml
security:
    role_hierarchy:
        ROLE_TEACHER: [ROLE_ASSESSMENT_GRADER]
        ROLE_ADMIN: [ROLE_ASSESSMENT_GRADER, ROLE_ASSESSMENT_MANAGER]
```

## Ce que le bundle enregistre

| Service | Enregistré |
|---|---|
| Les dépôts, `Attempts`, `Marking`, `BankAdministration`, `AttemptPresenter`, `AssessmentVoter` | toujours |
| L'écouteur de schéma | avec l'ORM |
| Les contrôleurs, la garde CSRF, la personne connectée | avec `pages` et TwigBundle |
| `phil:assessment:import` | avec Symfony Console |
| L'export et l'effacement | avec phil/privacy-bundle |
