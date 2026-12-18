<!-- phil-dev source-sha256=ce29018ce8ccc6c17096ecfba013e1422ec7e4dcc3456ce6ea52e9265566190e -->
# Formulaires

`TypedUrlType` est un seul champ texte, qui va vers un `TypedUrl` et en revient : le genre de l'adresse est détecté
parmi les `types` qu'il accepte.

```php
$builder->add('social', TypedUrlType::class, ['types' => [KnownUrlType::Facebook, KnownUrlType::Instagram]]);
```

- Il étend le `UrlType` de Symfony, avec `https` comme protocole par défaut : `instagram.com/shop` est lu comme
  `https://instagram.com/shop`.
- Un champ vide vaut `null` ; une adresse d'aucun genre accepté rend le champ invalide avec *This address is not one
  of the accepted kinds.*
- Avec `'strip_tracking' => true`, les paramètres de pistage — `utm_*`, `fbclid`, `gclid`… et les noms de
  `phil_url.tracking_parameters` — sont retirés de l'adresse gardée : un lien enregistré dans une fiche ne porte pas le
  pistage de quiconque l'a partagé.

Pour un lien de tout genre — une adresse courriel, un numéro de téléphone, une page de l'application —, voir
[`LinkType`](links.md).
