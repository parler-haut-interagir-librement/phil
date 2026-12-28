<!-- phil-dev source-sha256=8e21494280ad51740c4afa545e29605b308d4a14808cc08bd426acec74ddd08c -->
# Installation

```sh
composer require phil/live-preview-bundle
```

La recette Flex enregistre le bundle, écrit `config/packages/phil_live_preview.yaml` et
`config/routes/phil_live_preview.yaml`, et dit ce qu'il reste à faire. Sans Flex, enregistrez le bundle dans
`config/bundles.php`, après celui du kit qui le dessine :

```php
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
Phil\LivePreviewBundle\PhilLivePreviewBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente, avec le traducteur de
FrameworkBundle activé. Il n'a aucune table.

## Les routes

Importez-les derrière le pare-feu des personnes qui modifient le contenu :

```yaml
# config/routes/phil_live_preview.yaml
phil_live_preview:
    resource: '@PhilLivePreviewBundle/config/routes.php'
    prefix: /admin/_preview
```

| Route | Méthode et chemin | Réponse |
|---|---|---|
| `phil_live_preview_frame` | `GET /frame` | Le document vide où les aperçus sont écrits |
| `phil_live_preview_render` | `POST /render/{target}/{mode}/{id}` | La page rendue avec la saisie du formulaire, et ce que les vérifications ont trouvé |

## Les recettes du kit

Le panneau dessine ses boutons et sa liste avec deux recettes de `phil/ux-kit-bundle`, `button` et `select` :
installez-les comme le dit le
[guide du kit](https://github.com/parler-haut-interagir-librement/ux-kit-bundle/blob/main/doc/installation.md).
`symfony/ux-twig-component`, qui les affiche, vient avec ce bundle.

## Le contrôleur et la feuille de style

Avec `symfony/stimulus-bundle` et AssetMapper, activez le contrôleur dans `assets/controllers.json` :

```json
{
    "controllers": {
        "@phil/live-preview-bundle": {
            "live-preview": { "enabled": true, "fetch": "eager" }
        }
    }
}
```

L'import map a besoin de `@hotwired/turbo` 8.0.13 ou plus récent :
`php bin/console importmap:require @hotwired/turbo`. Turbo se charge avec le premier aperçu. Si la page n'a pas encore
chargé Turbo à ce moment, le contrôleur désactive sa navigation (Turbo Drive), pour que le reste de votre
administration ne change pas.

Ajoutez la feuille de style à la page du formulaire :

```twig
<link rel="stylesheet" href="{{ asset('phil-live-preview/live-preview.css') }}">
```

## En-têtes

Le cadre envoie sa propre `Content-Security-Policy` et `X-Frame-Options: SAMEORIGIN`. Un serveur web ou un proxy qui
ajoute `X-Frame-Options: DENY` ou `frame-ancestors 'none'` à toutes les réponses laisse le cadre vide : excluez-en le
chemin du cadre. La page du formulaire a besoin de `frame-src 'self'` quand sa propre politique limite les cadres.

Si cette page envoie `Cross-Origin-Opener-Policy: same-origin`, envoyez le même en-tête avec le cadre : sans lui, le
navigateur coupe la fenêtre de l'aperçu du panneau, et elle reste vide.

## Quand l'aperçu reste vide

Le panneau dit pourquoi, avec des mots pour la personne qui écrit. Il ne nomme aucun en-tête, aucune adresse ni aucune
erreur de votre site :

| Ce que dit le panneau | Ce qu'il faut regarder |
|---|---|
| Un réglage de sécurité bloque l'aperçu | Le serveur donne la page du cadre, et le navigateur la refuse : `X-Frame-Options` ou `frame-ancestors` sur le cadre, `frame-src` sur la page du formulaire. La console du navigateur nomme l'en-tête. |
| La session semble terminée | Le pare-feu a répondu par une redirection ou `401`. Toute autre redirection de ces routes, vers une autre langue par exemple, est lue de la même façon. |
| Le navigateur retient les témoins | Les témoins sont désactivés, ou votre administration est encadrée par un autre site, où `SameSite` ou le navigateur les retient. |
| L'aperçu est à une autre adresse | Les routes du bundle ont un `host` ou un protocole différent de ceux de la page du formulaire : importez-les pour les mêmes. |
| L'aperçu ne peut pas s'afficher dans cette page | Une autre page répond à la place du cadre : une erreur, ou une route qui passe avant. |

Protégez le chemin des routes par `access_control`, pour distinguer une session terminée d'un refus : sans lui, les
voters refusent la personne anonyme, et la réponse est la `404` d'un contenu qui n'existe pas.

Quand une session est terminée, le panneau demande une fois de plus la page du formulaire, pour que la prochaine
connexion y revienne plutôt qu'au cadre vide. Une fois la personne reconnectée dans un autre onglet, le prochain
changement du formulaire recharge le cadre et montre l'aperçu.
