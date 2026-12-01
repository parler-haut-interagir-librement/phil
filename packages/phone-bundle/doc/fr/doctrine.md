<!-- phil-dev source-sha256=d7bfbbd144508f34e1eded5a9129f8f15686e868f006931680f9cd04df4c3293 -->
# Doctrine

Avec DoctrineBundle, le bundle enregistre le type de colonne `phil_phone` : un `PhoneNumber` dans un `VARCHAR(33)`, en
E.164 avec son poste écrit à la façon de la RFC 3966, `+15145550123;ext=12`. Trente-trois caractères contiennent le
plus long numéro qu'accepte `PhoneNumber::parse()` : `+`, un indicatif de pays de trois chiffres, un numéro national
de dix-sept, `;ext=` et un poste de sept. Une colonne créée en `VARCHAR(32)` est élargie par la prochaine migration
que génère Doctrine.

```php
#[ORM\Column(nullable: true)]
private ?PhoneNumber $phone = null;
```

La colonne ne nomme aucun type : le bundle associe une propriété de type `PhoneNumber` à `phil_phone`, après le mappeur
de champs typés de l'application, et une colonne qui nomme son `type` le garde.

Une valeur qui n'est pas un `PhoneNumber` est refusée à l'écriture ; un texte stocké qui n'est pas un numéro est
refusé à la lecture.
