<!-- phil-dev source-sha256=15875967fcfba61cf843bd74890d82bf5604f98a68e40cf97a80ec3bef8967fd -->
# Doctrine

Avec `doctrine/dbal` et DoctrineBundle, le type de colonne `phil_url` garde un `Url` normalisé dans un `VARCHAR(2048)` :

```php
#[ORM\Column]
public Url $website;
```

La colonne ne nomme aucun type : le bundle associe une propriété de type `Url` à `phil_url`, après le mappeur de champs
typés de l'application, et une colonne qui nomme son `type` le garde.

Une adresse et son genre sont deux colonnes que l'application mappe elle-même, le genre avec sa propre enum :

```php
#[ORM\Column]
private Url $url;

#[ORM\Column(enumType: KnownUrlType::class)]
private KnownUrlType $kind;

public function link(): TypedUrl
{
    return TypedUrl::of($this->kind, $this->url);
}
```

Le type de colonne est la seule partie du bundle qui a besoin de `doctrine/dbal`. Sans lui, le bundle démarre et laisse le
type de côté ; `column_type: true` transforme cette absence en refus à la construction du conteneur, et
`column_type: false` laisse le type de côté même avec Doctrine installé (voir [Installation](installation.md#column_type)).
