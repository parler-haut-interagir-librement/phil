<!-- phil-dev source-sha256=bf18a98a232ba5162d00b23691046f880b1274408955c68954c0b547fdce51f9 -->
# Actions et résultats

## Les sept actions

| Action | Argument | Ce que fait le site |
|---|---|---|
| `Action::Block` | aucun | Refuse le texte : son auteur voit quels mots et les change. |
| `Action::Hold` | aucun | Garde le texte pour l'approbation d'un modérateur avant que quiconque le voie. |
| `Action::Flag` | aucun | Publie le texte et le signale aux modérateurs. |
| `Action::Censor` | aucun | Masque les mots, un masque par caractère. |
| `Action::Replace` | le remplacement, jusqu'à 200 caractères, vide permis | Met le remplacement à la place des mots. |
| `Action::Link` | une adresse http ou https absolue, normalisée par `phil/url` | Fait des mots un lien vers l'adresse. |
| `Action::Tag` | une étiquette de 1 à 64 lettres, chiffres, espaces, `_` ou `-` | Donne l'étiquette au texte. |

`Action::takesArgument()` dit si une entrée de l'action porte un argument ; une entrée refuse un argument que son
action ne prend pas, et en exige un si son action en prend un. `Action::rewrites()` est vrai pour censurer, remplacer et
lier.

## Le résultat d'un texte

`ScanResult::outcome()` donne un seul `Outcome` pour tout le texte :

1. `Outcome::Block` quand une entrée de blocage a correspondu ;
2. sinon `Outcome::Hold` quand une entrée de rétention a correspondu ou que le balayage est incomplet ;
3. sinon `Outcome::Publish`, réécrit quand des entrées de censure, de remplacement ou de lien ont correspondu.

Un balayage est incomplet (`isIncomplete()`) quand une expression régulière a abandonné devant le texte (son entrée est
listée dans `failed`), quand le texte contenait plus de correspondances que le scanner n'en garde (`truncated`, 1 000
par défaut), ou quand ses mots n'ont pas pu être lus. Un balayage incomplet retient le texte : tout ce qui n'a pas été
vérifié attend une personne.

Les signalements et les étiquettes s'appliquent quel que soit le résultat : `isFlagged()` dit au site d'avertir ses
modérateurs, et `tags()` liste chaque étiquette une fois, dans l'ordre du texte. `isClean()` est vrai quand rien n'a
correspondu et que rien n'a échoué.

## Correspondances

`ScanResult::$hits` liste chaque `Hit` dans l'ordre du texte ; les correspondances qui commencent au même endroit
viennent d'abord de la plus longue, puis dans l'ordre de la liste. Une correspondance porte l'identifiant, l'action et
l'argument de son entrée, le décalage en octets et la longueur de la correspondance, et le texte trouvé tel que tapé.
`hitsFor(Action::Block)` garde les correspondances d'une seule action, par exemple pour dire à un auteur quels mots
changer.

Le bouton d'essai d'une page de réglages montre les correspondances de `Scanner::test($entry, $sample)`.

## Réécriture

`ScanResult::segments()` découpe le texte en valeurs `Segment` : du texte brut, et du texte à montrer comme un lien
avec son adresse normalisée. Les mots censurés sont masqués par un `■` par caractère perçu par l'utilisateur ; passez
un autre masque de 1 à 4 caractères, `segments('*')`, et les mots remplacés cèdent la place à leur remplacement.
`rewritten()` joint les segments en texte brut, les liens gardés comme leurs mots.

Quand des réécritures se chevauchent, celle qui commence en premier l'emporte, puis la plus longue, puis la censure
avant le remplacement avant le lien, puis la première entrée de la liste ; les autres sont ignorées.

Un segment n'est jamais échappé : le moteur de rendu l'échappe pour sa sortie. Dans Twig :

```twig
{% for segment in result.segments %}
    {%- if segment.link -%}
        <a href="{{ segment.link }}" rel="nofollow ugc">{{ segment.text }}</a>
    {%- else -%}
        {{ segment.text }}
    {%- endif -%}
{% endfor %}
```

L'adresse d'une entrée de lien est passée par `phil/url` à la construction de l'entrée : c'est donc toujours une
adresse http ou https absolue, jamais `javascript:` ni un chemin relatif.

## Où balayer

Balayez le texte qu'un auteur a écrit (la source d'une publication, d'un commentaire, d'un message, d'un champ de
profil) avant qu'il soit stocké ou publié, et gardez la source telle qu'écrite : réécrivez-la à l'affichage, de sorte
qu'un changement de la liste s'applique aussi aux anciens textes et qu'un modérateur voit toujours ce que l'auteur a
tapé. Stockez le résultat, les signalements et les étiquettes avec le texte.

Balayer du balisage (HTML, Markdown) fonctionne, puisque les balises et leurs attributs sont surtout des non-mots ;
balayez plutôt le texte que montre le balisage quand il contient des mots à lui, comme des adresses de liens, qui ne
devraient pas être surveillés.
