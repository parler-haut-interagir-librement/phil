<!-- phil-dev source-sha256=b3bf766cc2c4e45b1e30d50444a73dcc16abf996630f56f1207b460eee1f3f41 -->
# Gabarits

Le bundle fournit deux gabarits Twig et leurs messages anglais et français, dans le domaine `phil_profiles`. Il n'a ni
route ni contrôleur : l'application rend les gabarits depuis ses propres contrôleurs, et `ProfilePages` a déjà retiré
chaque partie que le lecteur ne peut pas voir. TwigBundle trouve les gabarits sous `@PhilProfiles`.

## La page d'un profil

```php
$view = $pages->view($owner, $viewer) ?? throw $this->createNotFoundException();

return $this->render('@PhilProfiles/profile.html.twig', [
    'profile' => $view,
    'person' => $pages->personJsonLd($owner, Url::fromString($this->generateUrl('member', ['member' => $owner], UrlGeneratorInterface::ABSOLUTE_URL))),
]);
```

| Variable | Contenu |
|---|---|
| `profile` | La `ProfileView`. Obligatoire. |
| `person` | La `Person` de schema.org de `ProfilePages::personJsonLd()`, nulle pour une page qu'un visiteur n'ouvre pas. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilProfiles/layout.html.twig` par défaut. |

La page montre le nom, les pronoms, la bio avec ses sauts de ligne, les champs et les liens. Un champ d'adresse web est
un lien, un champ de texte garde ses sauts de ligne. Le propriétaire voit à qui chaque champ se montre.

Un lien dont la page a été trouvée qui renvoie vers le membre est marqué `rel="me"`, que Mastodon et d'autres lisent
comme la preuve d'un même propriétaire, et étiqueté vérifié ; tout autre lien est `rel="nofollow ugc"`. Le gabarit
encode lui-même `person`, avec `<`, `>`, `&` et les guillemets échappés, pour qu'aucun nom ni aucune bio ne ferme
l'élément script.

L'étiquette d'un champ est son nom traduit dans le domaine `phil_profiles_fields`, que l'application remplit ; le nom
lui-même quand le domaine n'a pas ce message :

```php
// translations/phil_profiles_fields.en.php
return ['hometown' => 'Home town'];
```

Le bloc `actions`, sous les pronoms, reçoit les liens de l'application pour modifier le profil ou bloquer le membre.

## L'annuaire

```php
return $this->render('@PhilProfiles/directory.html.twig', [
    'entries' => $pages->directory($viewer, $filters, 21, $offset),
    'next_url' => $hasNext ? $this->generateUrl('members', ['page' => $page + 1]) : null,
]);
```

| Variable | Contenu |
|---|---|
| `entries` | La liste de `DirectoryEntry` de `ProfilePages::directory()`. Obligatoire. |
| `profile_route` | La route de la page d'un profil, avec `member` ; `phil_profiles_profile` par défaut. |
| `previous_url`, `next_url` | Les adresses des pages précédente et suivante ; un lien pour chacune qui n'est pas nulle. |
| `layout` | Une mise en page qui définit les blocs `head`, `title` et `content` ; `@PhilProfiles/layout.html.twig` par défaut. |

Le bloc `filters`, sous le titre, reçoit le formulaire de l'application sur les champs filtrables.

## Messages

L'application remplace un message dans son propre `translations/phil_profiles+intl-icu.<locale>.php`, et un gabarit
dans `templates/bundles/PhilProfilesBundle/`.
