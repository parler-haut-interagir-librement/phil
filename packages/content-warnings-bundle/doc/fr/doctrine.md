<!-- phil-dev source-sha256=490a1b4628daf8d5407935ae2d16e137c57221cf58b0fca258f630fe6bff1adb -->
# Doctrine

Le bundle enregistre le type de colonne `phil_content_warnings` lorsque DoctrineBundle est activé. Il conserve un
`ContentWarnings` dans une seule colonne JSON, tel que l'écrit `ContentWarnings::toArray()`, et fonctionne sur n'importe
quelle entité :

```php
use Phil\ContentWarnings\ContentWarnings;

#[ORM\Column(nullable: true)]
private ?ContentWarnings $warnings = null;
```

La colonne ne nomme aucun type : le bundle associe une propriété de type `ContentWarnings` à `phil_content_warnings`,
après le mappeur de champs typés de l'application, et une colonne qui nomme son `type` le garde.

```json
[{"theme":"gore","severity":"severe","note":"The final battle"},{"theme":"spiders"}]
```

`null` est stocké en `NULL` SQL, et l'absence d'avertissement en `[]`. Une valeur qui n'est ni null ni un
`ContentWarnings` est refusée avec l'`InvalidType` de Doctrine. Une valeur stockée qui n'est pas du JSON, qui s'imbrique
plus profondément qu'un avertissement ou que `ContentWarnings::fromArray()` refuse lève le `ValueNotConvertible` de
Doctrine, avec la cause jointe.

Les avertissements désignent les thèmes par leur clé : un thème retiré du catalogue reste dans la colonne, et
l'affichage se rabat sur sa clé.
