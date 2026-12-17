<!-- phil-dev source-sha256=03cec5b97732e5cbdddb70898efd9098b6b89463cbf899221bfa6d74761e2283 -->
# Installation

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2.2 avec FrameworkBundle, SecurityBundle et TwigBundle, et Doctrine DBAL
4.6 avec DoctrineBundle. Les pages ont besoin de la protection CSRF de Symfony et de Security : le conteneur refuse de
se construire sans elles, à moins que les pages soient désactivées.

## Installer

```sh
composer require phil/assessment-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_assessment.yaml` et `config/routes/phil_assessment.yaml`,
ce qui place les pages sous `/assessment`. Sans Flex :

```php
// config/bundles.php
return [
    // …
    Phil\AssessmentBundle\PhilAssessmentBundle::class => ['all' => true],
];
```

```yaml
# config/routes/phil_assessment.yaml
phil_assessment:
    resource: '@PhilAssessmentBundle/config/routes.php'
    prefix: /assessment
```

```yaml
# config/packages/framework.yaml
framework:
    csrf_protection: true
```

Les pages demandent une personne connectée par Symfony Security, selon l'identifiant de son utilisateur, et donnent les
rôles `ROLE_ASSESSMENT_GRADER` et `ROLE_ASSESSMENT_MANAGER` aux correcteurs et aux gestionnaires de la banque ; voir
[Configuration](configuration.md).

## Les tables

Avec l'ORM, le bundle ajoute ses tables au schéma que l'ORM génère pour sa connexion :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Sans l'ORM, l'application les crée à partir de `AssessmentTables::configure()` ; voir
[Stockage et vie privée](storage-and-privacy.md).

## Une première évaluation

La banque et ses évaluations viennent d'un document du format d'échange de phil/assessment, importé par un gestionnaire
sur `/assessment/admin` ou par la commande :

```sh
php bin/console phil:assessment:import questions.json
```

Une personne connectée ouvre ensuite `/assessment/{id}`, démarre une tentative, répond et l'envoie. Le JavaScript de la
minuterie vient avec le `assets/package.json` du bundle, que Symfony UX enregistre comme le contrôleur Stimulus
`phil--assessment-bundle--timer` ; les pages fonctionnent sans lui.
