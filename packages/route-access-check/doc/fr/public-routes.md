<!-- phil-dev source-sha256=20953da18b751f6927539a80146c32b26c1f667ef348e3510819abdb41ee7063 -->
# Routes publiques

Une route publique se déclare elle-même, pour qu'aucune route ne soit publique par omission. La déclaration porte sa
raison, et le rapport l'affiche à côté de la route.

## `#[PublicRoute]`

```php
use Phil\RouteAccessCheck\Attribute\PublicRoute;

final class SecurityController
{
    #[Route('/login', name: 'login')]
    #[PublicRoute(reason: 'The sign-in form is reached before signing in.')]
    public function login(): Response
    {
        // …
    }
}

#[PublicRoute(reason: 'The marketing pages.')]
final class PagesController
{
    // every action of the class is public
}
```

La raison est obligatoire : une fois rognée, elle n'est pas vide et compte au plus 500 caractères. Un
`#[PublicRoute]` dont la raison est vide ne déclare rien : la route reste non couverte, et sa règle dit pourquoi.
L'attribut ne change rien à l'exécution ; seule la vérification le lit.

## L'option de route

Une route sans classe de contrôleur — une redirection, une route de gabarit, une route d'un bundle — se déclare par
son option `public`, réglée à `true` ou à la raison :

```yaml
# config/routes.yaml
health:
    path: /health
    controller: App\Controller\HealthController
    options: { public: 'Probed by the load balancer.' }
```

```php
$routes->add('old_news', '/news')->redirectToRoute('blog')->options(['public' => true]);
```

`PublicRouteDetector` accepte un autre nom d'option quand l'application utilise déjà `public`.

### Routes de gabarit

Le raccourci `->template()` du configurateur de routes, dans Symfony 8.2, fixe la valeur par défaut `_template` d'une
route, et TwigBundle la change en appel à son `TemplateController` au chargement des routes. La vérification lit cette
route comme toute autre : son contrôleur est `TemplateController::templateAction`, qui ne porte aucun `#[PublicRoute]`,
donc une route de gabarit que tout le monde peut lire se déclare par l'option de route :

```php
$routes->add('legal', '/legal')->template('legal.html.twig')->options(['public' => 'The legal notice.']);
```

Sans l'option, et sans entrée `access_control` ni pare-feu qui couvre son chemin, la route de gabarit est non couverte.
Dans une application sans TwigBundle, le routeur refuse une route qui nomme un gabarit et aucun contrôleur au
chargement des routes, avant que la vérification ne les lise.

## Publique par la configuration

Deux règles de la configuration de sécurité couvrent aussi une route pour tout le monde :

- une entrée `access_control` dont les rôles se limitent à `PUBLIC_ACCESS` ;
- un pare-feu avec `security: false`.

Elles sont écrites pour un ensemble de chemins plutôt que pour une route, si bien qu'une déclaration au niveau de la
route reste la plus claire : la vérification accepte les deux.

## Contradictions

Une route déclarée publique au niveau de la route — par `#[PublicRoute]`, par l'option de route ou par
`IsGranted('PUBLIC_ACCESS')` — et protégée pour la même méthode est un conflit. La vérification s'exécute quand même :
la déclaration est donc fausse, et la route n'est pas accessible comme le croit son auteur. La cause habituelle est une
entrée `access_control` pour tout un préfixe, comme `^/admin`, qui correspond aussi à une page d'aide déclarée
publique. Restreignez l'entrée, ou donnez à la page sa propre entrée `PUBLIC_ACCESS` placée avant.

Une route protégée par `#[IsGranted]` derrière un pare-feu avec `security: false` est aussi un conflit : sans jeton,
la vérification refuse toujours.
