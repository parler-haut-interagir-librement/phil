<!-- phil-dev source-sha256=090569644178c04060f90b4fe0bdf3cfd713ce10cf0cf023e3225b733568e05a -->
# La vitrine

Le bundle peut servir les pages des recettes : une liste, puis pour chaque recette son exemple rendu, ses variantes, son
bac à sable, ses props et ses fichiers. Elles viennent du README, du `manifest.json` et du `component.json` de chaque
recette : rien n'est écrit deux fois. La vitrine est éteinte par défaut, et aucune route n'est chargée tant que
l'application ne l'importe pas.

## L'allumer

```yaml
# config/packages/phil_ux_kit.yaml
phil_ux_kit:
    showcase:
        enabled: true
```

```yaml
# config/routes/phil_ux_kit.yaml
phil_ux_kit_showcase:
    resource: '@PhilUxKitBundle/config/routes.php'
    prefix: /components
```

Il lui faut `symfony/routing`, `symfony/twig-bundle` et les recettes qu'appellent ses pages, `badge`, `breadcrumb`,
`collapsible`, `copy-button`, `playground`, `preview`, `scroll-area` et `skip-link` : celle qui manque est dans
l'avertissement des [recettes qu'appelle un bundle](installation.md#les-recettes-quappelle-un-bundle). Un exemple n'est
rendu que là où sa recette est installée aussi ; sinon la page montre son code et le dit, et la raison va au canal
`phil_ux_kit`, au niveau `info`.

N'importez les routes que là où la vitrine est allumée : sans ses services, elles répondent par une erreur. Pour garder
les pages hors de la production, mettez les deux fichiers sous `when@dev` ; pour les garder du public, mettez leur préfixe
derrière l'`access_control` de l'application.

| Route | Adresse | Page |
|---|---|---|
| `phil_ux_kit_showcase` | `/` | La liste des recettes |
| `phil_ux_kit_showcase_recipe` | `/{recipe}` | Une recette |
| `phil_ux_kit_showcase_playground` | `/{recipe}/playground` | Son exemple avec les props choisies, `?props[variant]=danger` |
| `phil_ux_kit_showcase_frame` | `/{recipe}/frame` | Son exemple seul, pour le cadre dont le lecteur change la largeur |

## La configuration

```yaml
phil_ux_kit:
    showcase:
        enabled: true
        directory: null                # the kit shown; this one when null
        translations_directory: null   # the translations the kit does not have; needs symfony/yaml
        translation_domain: null       # the domain of the texts of the examples; the default one when null
        left_out_lines:                # lines of an example not to render, for a file the site does not have
            before-after: ['logo="/logo.svg"']
```

`translations_directory` contient, pour la recette `button` en français, `button.fr.md`, un README, et `button.fr.yaml`,
les descriptions de ses props par leur nom. Le README du kit dans cette langue passe d'abord quand il existe. Ce qui n'est
pas traduit est montré en anglais, et marqué comme de l'anglais.

## Les pages du site

Les pages étendent `@PhilUxKit/layout.html.twig`, qui ne charge aucun script. Sans script, tout se lit, et le bac à sable
a son bouton. Pour que les composants bougent, remplacez la page dans
`templates/bundles/PhilUxKitBundle/layout.html.twig`, ou remplissez son bloc `javascripts` avec l'importmap de
l'application, contrôleurs Stimulus compris. Le cadre remplace le bloc `body` de la page : gardez ce bloc autour de
l'en-tête et du pied du site.

Avec `phil/markup-bundle`, le Markdown des README devient du HTML, assaini : permettez le format `markdown` dans sa
configuration. Avec `phil/highlight-bundle`, le code est coloré. Sans eux, les deux sont montrés comme ils sont écrits,
échappés.

Une politique de sécurité du contenu doit permettre `frame-src 'self'` et `connect-src 'self'` ; un en-tête
`X-Frame-Options: DENY`, ou `frame-ancestors 'none'`, sur les pages de la vitrine laisse le cadre vide.

## Ce qu'une requête peut changer

Le bac à sable prend les valeurs qu'offre une prop, et aucune autre : une prop ou une valeur inconnue est ignorée. Le
gabarit d'un exemple vient du kit seul ; les choix lui arrivent en variables, donc aucune requête n'écrit de gabarit dans
le cache de Twig.

Un exemple ne commence jamais ouvert ni en lecture : `open` et `autoplay` sont retirés, avec les props que ferme son
manifeste. Ses identifiants et les noms de ses champs ont un suffixe à eux, pour que deux exemples d'une page ne se mêlent
pas.

## Le manifeste d'une recette

La section `showcase` d'un `component.json`, facultative, dit ce que la page ne peut pas deviner :

| Clé | |
|---|---|
| `isWide` | `true` pour un exemple qui a besoin de la largeur : ses variantes l'une sous l'autre, et un cadre à redimensionner |
| `isFramed` | `true` pour une recette qui prend toute la page : rendue dans le cadre seul, sans variantes ni bac à sable |
| `closed` | Les props à laisser à `false` dans les exemples, en plus d'`open` et d'`autoplay` |
| `values` | Les valeurs à offrir pour une prop dont le type n'en liste aucune |

## Limites connues

- Avec un sous-dossier pour les composants, un exemple qui nomme un contrôleur, comme `celebration#play`, garde le nom que
  le contrôleur a sans lui.
- Un exemple qui lit une variable ou une route de l'application montre seulement son code.
