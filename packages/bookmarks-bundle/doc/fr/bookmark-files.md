<!-- phil-dev source-sha256=918462bc64f3bcfba8c54d03577643de3ea9cdce2ff13eba34ac6126a9ca6e8a -->
# Fichiers de signets

`BookmarkFiles` lit et écrit les fichiers de signets Netscape que chaque navigateur, Shaarli et linkding exportent et
importent. Un membre apporte les signets qu'il gardait ailleurs, et emporte les siens.

## L'import

L'import se fait en deux temps : l'aperçu, qui n'écrit rien, puis l'import lui-même, qui relit le même fichier et fait
ce que l'aperçu a montré.

```php
$preview = $files->preview($memberId, $html);   // shown with @PhilBookmarks/import.html.twig
$done = $files->import($memberId, $html);       // once the member confirms
```

L'application garde le fichier entre les deux temps, dans la session ou un fichier temporaire : le bundle ne garde rien.

Chaque lien du fichier devient une ligne avec un seul résultat :

| Statut | Ce que fait l'import |
|---|---|
| `new` | Le met en signet, avec le titre du lien comme libellé — son adresse quand il n'en a pas —, sa note, sa liste et sa date. |
| `kept` | Le laisse : le membre garde déjà sa cible, avec sa propre note et sa propre liste. |
| `repeated` | Le laisse de côté : un lien plus haut dans le fichier mène à la même cible. |
| `unlinked` | Le laisse de côté : l'application n'a aucune cible pour son adresse. |
| `refused` | Le laisse de côté : son type n'est pas mis en signet, ou la politique le refuse au membre. |

Ce qui est gardé de chaque lien :

- **La note**, le texte de son `<DD>`, sur autant de lignes qu'elle en a : une note en deux paragraphes reste en deux
  paragraphes, et reste avec son propre lien même juste avant le suivant. Un `<BR>` est un saut de ligne ; une
  tabulation devient une espace. Une note de plus de 1 000 caractères est coupée, et l'aperçu le dit.
- **Le dossier**, qui devient une liste du membre, trouvée quelle que soit sa casse ou créée ; des dossiers imbriqués
  font une liste nommée par leur chemin, joint par « / », coupée à 100 caractères. Deux liens de même titre dans un
  dossier restent deux signets.
- **La date** de `ADD_DATE`, quand elle est passée ; la date de l'import sinon.
- **La confidentialité** : chaque signet importé est privé, quoi que dise le fichier, et l'import ne partage aucune
  liste. L'aperçu montre « privé » sur chaque ligne, et dit quand le fichier marquait un lien public (`PRIVATE="0"`).

Les étiquettes sont montrées dans l'aperçu et ne sont pas gardées : un signet n'en a pas.

Rien n'est écrit quand les signets ou les listes dépasseraient les limites du membre : `import()` lance `LimitReached`
avant sa première écriture. Un fichier de plus de 16 Mio, ou de plus de 100 000 liens, lance `InvalidBookmark`.

Chaque signet s'écrit d'un coup avec sa note et sa liste. Quand un abonné de `BookmarkAdded` lance une exception,
l'import s'arrête là : les signets déjà écrits sont complets, et le même fichier importé de nouveau ajoute le reste.

Le fichier est du HTML que personne ne vérifie : il est lu par ses balises, jamais analysé comme un document, et chaque
texte est décodé, débarrassé de l'UTF-8 invalide et des caractères de contrôle. Le lecteur est fuzzé
(`phil-dev fuzz netscape`).

## L'export

```php
return new Response($files->export($memberId), headers: [
    'Content-Type' => 'text/html; charset=UTF-8',
    'Content-Disposition' => 'attachment; filename="bookmarks.html"',
]);
```

Chaque liste est un dossier, par nom, puis viennent les signets hors liste ; dans chacun, le plus ancien d'abord, avec
sa note, sa date et `PRIVATE="1"`. Une cible sans adresse est laissée de côté, et une liste sans signet aussi. Un fichier
exporté puis importé de nouveau par un autre membre, ou dans une autre application, redonne le même fichier.

Le format contient des adresses et aucun rappel : `omissions()` dit quels signets le fichier laisse de côté faute
d'adresse, et lesquels y sont sans le rappel qui attend. Montrez-les avant le téléchargement, avec
`@PhilBookmarks/export.html.twig` ; l'export d'une demande d'accès les contient tous
([Rappels et vie privée](reminders-and-privacy.md#export-et-effacement)).

```php
$omissions = $files->omissions($memberId);

$omissions->withoutAddress;  // the bookmarks that are not in the file
$omissions->withoutReminder; // the bookmarks in the file whose reminder is not
$omissions->isEmpty();
```

## Les adresses

Un fichier de signets contient des adresses, et un signet vise quelque chose de l'application.
`TargetLinksInterface` va de l'un à l'autre :

```php
use Phil\BookmarksBundle\Application\Contract\TargetLinksInterface;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

final readonly class CourseLinks implements TargetLinksInterface
{
    public function targetOf(string $url): ?Target
    {
        return 1 === preg_match('~^https://courses\.example\.org/lessons/(\d+)$~D', $url, $match)
            ? new Target('lesson', $match[1])
            : null;
    }

    public function urlOf(Target $target): ?string
    {
        return 'lesson' === $target->type ? 'https://courses.example.org/lessons/'.$target->id : null;
    }
}
```

`LinkTargets`, par défaut, fait d'une adresse `http` ou `https` de 191 octets au plus sa propre cible, du type `link`,
et la redonne à l'export : utile quand les membres gardent des liens vers n'importe où. Nommez `link` dans
`target_types` quand les types sont restreints.
