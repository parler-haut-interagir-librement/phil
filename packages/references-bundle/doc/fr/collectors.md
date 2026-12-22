<!-- phil-dev source-sha256=f195658b8cdd641dd483f55ed610cf5899e07ad59600e91f1b5553eba2022350 -->
# Collecteurs et cibles

## Un collecteur

Un `ReferenceCollector` trouve vers quoi pointe un genre de source. Le champ est l'endroit où se trouve le lien : une
propriété, un chemin dans un document JSON — `blocks.2.image` —, fait de lettres, de chiffres, de `_`, `.`, `:`, `-` et
de crochets.

```php
final readonly class PageReferences implements ReferenceCollector
{
    public function supports(object $source): bool { return $source instanceof Page; }

    public function sourceOf(object $source): ResourceReference { return ResourceReference::of('page', $source->id); }

    public function collect(object $source): iterable
    {
        foreach ($source->blocks as $index => $block) {
            if (isset($block['image'])) {
                yield new Link('blocks.'.$index.'.image', ResourceReference::of('image', $block['image']));
            }
        }
    }
}
```

### Forte ou faible

Un `Link` a une force, son troisième argument. **Une référence forte, la valeur par défaut, a besoin de sa cible** : la
supprimer est refusé. **Une référence faible la laisse partir** : un « voir aussi », une suggestion dont la page peut se
passer. Ses usages sont listés comme les autres, et `phil:references:check` la signale une fois sa cible disparue.

```php
yield new Link('related.0', ResourceReference::of('page', $id), ReferenceStrength::Weak);
```

Quand un collecteur donne deux fois le même champ et la même cible, le lien fort est gardé.

## Une cible

Un `ReferenceTarget` connaît un genre de ressource qu'utilisent les autres : si une ressource existe encore, et quelle
référence correspond à un objet. Sans cible, un genre ne voit jamais une suppression refusée ni ses liens rompus
vérifiés.

```php
final readonly class ImageReferences implements ReferenceTarget
{
    public function kind(): string { return 'image'; }

    public function exists(string $id): bool { return null !== $this->images->find($id); }

    public function referenceOf(object $resource): ?ResourceReference
    {
        return $resource instanceof Image ? ResourceReference::of('image', $resource->id) : null;
    }
}
```

Avec l'autoconfiguration, le bundle trouve les deux.

## Ce que fait un *flush*

Avec `track_entities`, `ReferenceTrackingListener` surveille les *flush* de sa connexion :

- avant le *flush*, **supprimer une cible est refusé tant qu'une source qui reste y tient par une référence
  forte** : `StillReferenced`, et le *flush* est annulé. Une source supprimée dans le même *flush* ne compte pas ;
- après le *flush*, une source insérée ou mise à jour voit ses liens collectés de nouveau, une source supprimée les
  voit oubliés, dans l'ordre des *flush*. Seuls les liens qui ont changé sont écrits : une source enregistrée sans
  changement de ses liens coûte une lecture de ses usages, et une de sa ligne quand elle a été mise à jour.

**Une source mise à jour est collectée telle que la base la contient, pas depuis la mémoire.** Doctrine n'écrit que les
champs qui ont changé : une page ouverte avant qu'un collègue y ajoute une image, puis enregistrée avec un nouveau titre,
laisse cette image dans ses blocs. Collectée depuis la mémoire, la page perdrait l'usage de l'image, qui pourrait alors
être supprimée. Le bundle relit la ligne par un gestionnaire d'entités à lui, sans les filtres qu'a activés
l'application ; l'entité de l'application reste telle quelle. Une copie périmée qui écrase les blocs eux-mêmes retire bel
et bien l'image, et son usage avec elle : c'est une colonne `#[ORM\Version]` qui refuse une telle écriture.

La référence d'une source supprimée est lue avant le *flush*, pendant que son identifiant est connu : Doctrine vide un
identifiant généré une fois la ligne supprimée. Un *flush* qui échoue ferme son gestionnaire d'entités, et ce qu'il
aurait enregistré disparaît avec lui. Vider le gestionnaire d'entités, ou le `kernel.reset` du conteneur entre les
messages d'un *worker*, le fait aussi disparaître.

Appelez `References::assertUnused()` avant de supprimer, pour montrer un message à la personne plutôt qu'un *flush*
annulé ; l'écouteur est le filet de sécurité. Pour des sources qui ne sont pas des entités Doctrine, appelez
vous-même `refresh()` et `forget()`, `refresh()` avec une source qui vient d'être lue : il se fie à ce qu'il reçoit.
