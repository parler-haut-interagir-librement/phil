<!-- phil-dev source-sha256=f9ac25b767e6b48b02b03673e91f8604f465bdef9effa0c8c548b9016074def9 -->
# Installation

```sh
composer require phil/reputation-bundle
```

Le bundle demande PHP 8.5 avec sodium, Symfony 8.2 et Doctrine DBAL 4.6. La recette l'enregistre ; sans elle, ajoutez
`Phil\ReputationBundle\PhilReputationBundle::class => ['all' => true]` à `config/bundles.php`.

## La table

Avec Doctrine ORM, la table `phil_reputation_entry` rejoint le schéma que Doctrine compare :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Sans l'ORM, appelez `ReputationTables::configure($schema, platform: $platform)` dans une de vos migrations.

MySQL doit être en version 8.0.17 ou plus récente : la table emploie une collation qui n'ignore ni la casse ni une
espace à la fin d'un identifiant.

## Le verrou

Deux reconnaissances simultanées d'un même membre pourraient passer toutes deux le contrôle des votes en série. Le
bundle les fait passer une à la fois avec `symfony/lock`, quand `framework.lock` est réglé. Avec plusieurs serveurs,
choisissez un stockage qu'ils partagent, comme Redis ou la base de données. Sans verrou, aucune reconnaissance ne se
perd ni ne compte deux fois, mais des votes en série envoyés au même instant pourraient tous compter.

## Les contributions

Un historique nomme des contributions, comme `answer:42`. Le bundle les cache toutes jusqu'à ce qu'un de vos services
dise lesquelles un lecteur peut voir, avec leur titre et leur page :

```php
use Phil\ReputationBundle\Application\Contract\SubjectDirectoryInterface;
use Phil\ReputationBundle\Application\SubjectView;

final readonly class ReputationSubjects implements SubjectDirectoryInterface
{
    public function __construct(private AnswerRepository $answers, private UrlGeneratorInterface $urls)
    {
    }

    public function visibleTo(string $reader, array $subjects): array
    {
        $views = [];

        foreach ($this->answers->readableBy($reader, $subjects) as $answer) {
            $views['answer:'.$answer->id()] = new SubjectView($answer->title(), $this->urls->generate('app_answer', ['id' => $answer->id()]));
        }

        return $views;
    }
}
```

```yaml
# config/packages/phil_reputation.yaml
phil_reputation:
    subjects: App\Reputation\ReputationSubjects
```

Laissez de côté une contribution supprimée ou devenue privée : sa ligne reste, sans son titre.

## Les pages

Les pages demandent `symfony/security-bundle`, `symfony/twig-bundle`, `symfony/translation` et `symfony/security-csrf`,
avec la protection CSRF activée.

```yaml
# config/packages/phil_reputation.yaml
phil_reputation:
    pages:
        enabled: true
        layout: 'base.html.twig'
        moderator_role: ROLE_MODERATOR
```

```yaml
# config/routes/phil_reputation.yaml
phil_reputation:
    resource: '@PhilReputationBundle/config/routes.php'
    prefix: /reputation
```

Les pages se dessinent avec les recettes de
[phil/ux-kit-bundle](https://github.com/parler-haut-interagir-librement/ux-kit-bundle), à activer avec
`symfony/ux-twig-component` ; installez-les une fois :

```sh
bin/console ux:install skip-link --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
bin/console ux:install table --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
bin/console ux:install timeline --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

Elles étendent la mise en page du kit. Une mise en page à vous, nommée dans `pages.layout`, définit deux blocs, `title`
et `content`.

Un membre est nommé par l'identifiant d'utilisateur du jeton de sécurité. Si le vôtre est une adresse de courriel, que
la librairie refuse, nommez un service `CurrentMemberInterface` dans `pages.current_member`.
