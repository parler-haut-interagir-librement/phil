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

| Option | Default | What it does |
|---|---|---|
| `connection` | `default` | The Doctrine connection of the tables. |
| `grace_seconds` | `10` | The seconds after the deadline during which an answer the network delayed is still recorded, 0 to 120. |
| `person` | `null` | The service that gives the person signed in, a `CurrentPerson`; the user of Symfony Security when null. |
| `pages` | `true` | Whether the bundle registers its pages, with Twig. |
| `layout` | `@PhilAssessment/layout.html.twig` | The template the pages extend, which defines the blocks `title` and `content`. |
| `roles.take` | `null` | The role a person needs to take an assessment; any person signed in when null. |
| `roles.grader` | `ROLE_ASSESSMENT_GRADER` | The role of the markers, who mark essays and see every result. |
| `roles.manager` | `ROLE_ASSESSMENT_MANAGER` | The role of the managers of the bank. |

The roles are checked through Symfony's access decision manager, so that the role hierarchy of the application counts:

```yaml
security:
    role_hierarchy:
        ROLE_TEACHER: [ROLE_ASSESSMENT_GRADER]
        ROLE_ADMIN: [ROLE_ASSESSMENT_GRADER, ROLE_ASSESSMENT_MANAGER]
```

## What the bundle registers

| Service | Registered |
|---|---|
| The repositories, `Attempts`, `Marking`, `BankAdministration`, `AttemptPresenter`, `AssessmentVoter` | always |
| The schema listener | with the ORM |
| The controllers, the CSRF guard, the person signed in | with `pages` and TwigBundle |
| `phil:assessment:import` | with Symfony Console |
| The export and the erasure | with phil/privacy-bundle |
