<!-- phil-dev source-sha256=6e76120aa55d3bec0ac91a18d18536c78557a75545d895c5d2db116bcbabafec -->
# Lecture d'une page

Les octets d'une page ne bornent pas ce que coûte sa lecture. L'analyseur HTML5 de PHP, `Dom\HTMLDocument`, suit la
norme HTML : il rouvre, dans chaque nouveau bloc, les éléments de mise en forme laissés ouverts, avec leurs attributs.
Mesuré sur PHP 8.5 :

| Une page de | Qui contient | Coûte |
|---|---|---|
| 9 Kio | 250 `<b>` laissés ouverts, puis 1 700 paragraphes | 180 Mio |
| 250 Ko | 50 000 `<div>` imbriqués | 3 secondes |
| 1 Mo | 200 000 attributs dans une seule balise | 100 secondes |

Manquer de mémoire tue le processus : aucun `catch` ne le voit, et une file qui reprend à la même page meurt encore.
`HtmlGuard` le dit avant que l'arbre soit bâti :

```php
use Dom\HTMLDocument;
use Phil\SafeHttp\HtmlGuard;

if (!HtmlGuard::accepts($page->body)) {
    return; // read as a page that did not answer
}

$document = HTMLDocument::createFromString($page->body, \LIBXML_NOERROR, 'UTF-8');
```

Donnez-lui les octets mêmes que l'analyseur lira, une fois coupés.

## Ce qu'elle compte

Un seul passage sur les balises additionne ce que l'arbre prend au plus : les éléments, les textes, les attributs, les
éléments de mise en forme rouverts, et les éléments ouverts et les attributs que l'analyseur parcourt. Le passage
s'arrête dès qu'un budget est dépensé.

| Budget | Valeur |
|---|---|
| Mémoire | `HtmlGuard::MAX_MEMORY`, 64 Mio, ou le deuxième argument de `accepts()`, pour un processus à qui il en reste moins |
| Pas | `HtmlGuard::MAX_STEPS`, 50 millions, ou son troisième argument : une fraction de seconde, 10 000 éléments imbriqués ou 10 000 attributs dans une seule balise |

Une balise fermante que l'analyseur pourrait ignorer ne ferme rien dans le compte : une page fautive compte plus qu'elle
ne coûte. Les pages des sites ordinaires restent bien en dessous ; une page de 1 Mio faite de balises seules, sans
texte, est refusée.

## Ce qu'elle refuse sans compter

- Un octet NUL ou d'échappement : une page en UTF-16 ou en ISO-2022-JP cache ses balises à un lecteur d'octets.
- Du balisage dans une section CDATA, ou dans un `title`, un `style` ou un autre élément de texte à l'intérieur de `svg`,
  `math`, `select` ou `frameset` : l'analyseur le lit comme des balises ou comme du texte, selon ce qui précède.

Elle ne dit rien de ce que la page contient : les scripts, les liens et les textes restent ceux d'un autre site.
