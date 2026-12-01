<!-- phil-dev source-sha256=403dfb57866a2a0b85f5057ed9c84b6d82b7a9f6f469092f3e3f2f23cfd26ec1 -->
# Doctrine

Avec DoctrineBundle, le bundle enregistre le type de colonne `phil_opening_hours` : des `OpeningHours` dans une seule
colonne JSON, tels que les écrit l'`OpeningHoursArray` de `phil/opening-hours`.

```php
#[ORM\Column(nullable: true)]
private ?OpeningHours $hours = null;
```

La colonne ne nomme aucun type : le bundle associe une propriété de type `OpeningHours` à `phil_opening_hours`, après le
mappeur de champs typés de l'application, et une colonne qui nomme son `type` le garde.

Une valeur qui n'est pas un `OpeningHours` est refusée à l'écriture. Un texte stocké qui n'est pas du JSON, qui
s'imbrique sur plus de 6 niveaux ou qui ne contient pas d'heures est refusé à la lecture.
