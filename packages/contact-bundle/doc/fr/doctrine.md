<!-- phil-dev source-sha256=80ea9e1f0dac9bf40f4230ec583dbae28c73c647ee80566cfec68816949d3725 -->
# Doctrine

Avec DoctrineBundle, le bundle enregistre le type de colonne `phil_contact` : un `ContactCard` dans une seule colonne
JSON, tel que l'écrit `ContactCardArray` de `phil/contact`. Aucune table par propriétaire : une boutique, une personne,
une organisation conservent chacune leur fiche dans une colonne qui leur est propre.

```php
#[ORM\Column(nullable: true)]
private ?ContactCard $contact = null;
```

La colonne ne nomme aucun type : le bundle associe une propriété de type `ContactCard` à `phil_contact`, après le mappeur
de champs typés de l'application, et une colonne qui nomme son `type` le garde.

Une valeur qui n'est pas un `ContactCard` est refusée à l'écriture ; un texte stocké qui n'est pas du JSON, qui est
imbriqué sur plus de 8 niveaux ou qui n'est pas une fiche est refusé à la lecture.

## Les noms structurés

Le nom structuré d'une fiche est gardé dans la même colonne, sous la clé `structuredName` qu'écrit `ContactCardArray`.
Le type de colonne et le schéma SQL ne changent pas : aucune migration Doctrine n'est nécessaire. Une fiche enregistrée
sans nom structuré est relue sans nom structuré, son `name` restant son seul nom, et en reçoit un la prochaine fois
qu'elle est enregistrée avec un. Une application qui veut les parties des noms qu'elle garde déjà les demande dans le
formulaire de la fiche, avec `structured_name`, ou les remplit elle-même et enregistre de nouveau les fiches.
