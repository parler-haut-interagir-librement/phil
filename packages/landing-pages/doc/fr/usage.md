<!-- phil-dev source-sha256=cbeb2f29e34d80c9827a931d623f9950342d1d1eee892ea33439c750b12f8d10 -->
# Utilisation

## Les sections

Une page est une liste de sections, dans l'ordre que choisit l'administration. Sa structure n'est pas verrouillée :
n'importe quelle section va n'importe où, autant de fois qu'il le faut, et l'administration peut les changer en tout
temps.

| Section | Porte |
|---|---|
| `Hero` | Un titre principal, un chapeau facultatif, une `Action` facultative et une `Image` facultative. |
| `Proof` | Des `Testimonial` signés, au moins un, et un titre facultatif. |
| `Benefits` | Des `Benefit`, au moins un, chacun un titre et un texte facultatif, et un titre facultatif. |
| `CallToAction` | Une `Action`, avec un titre et une note facultatifs, comme une date limite ou un prix. |
| `Faq` | Des `Question`, au moins une, chacune repliée sous sa question, et un titre facultatif. |
| `Form` | L'identifiant d'un formulaire du site, et un titre facultatif. |

Chaque texte est rogné, en UTF-8, sans caractère de contrôle autre que la tabulation et le saut de ligne ; un texte
facultatif laissé vide est omis. Une ligne vide dans une citation, un texte ou une réponse commence un paragraphe, et
un simple saut de ligne en reste un.

Une `Action` est un libellé et une adresse : un chemin du site (`/festival`), une ancre de la page (`#register`), ou
une adresse `http`, `https`, `mailto` ou `tel`. Une adresse qui commence par `//` ou `/\`, porte une partie
utilisateur ou emploie un autre schéma, comme `javascript:` ou `data:`, est refusée. Une `Image` vient d'un chemin du
site ou d'une adresse `http` ou `https` ; son texte de remplacement est obligatoire, et vide seulement pour une image
qui ne dit rien de plus que le titre principal. Sa largeur et sa hauteur, quand elles sont données, évitent que la
page saute pendant son chargement.

## La page

```php
use Phil\LandingPages\{LandingPage, Schedule};
use Phil\LandingPages\Section\{Action, Faq, Form, Hero, Question};

$page = new LandingPage(
    'festival-2027',
    'Festival 2027',
    [
        new Hero('Play with us', 'Three days, three hundred tables.', new Action('Register', '#register')),
        new Faq([new Question('Is it free?', 'Yes.')]),
        new Form('festival-signup', 'Register'),
    ],
    description: 'Three days of games in Québec.',
    schedule: new Schedule(new DateTimeImmutable('2027-01-01T09:00:00-05:00'), new DateTimeImmutable('2027-03-01T00:00:00-05:00')),
    afterExpiry: '/festival',
    campaign: 'festival-2027',
);
```

Le slug compte jusqu'à 100 lettres minuscules et chiffres, en mots joints par `-`. `noindex` tient la page hors des
moteurs de recherche, comme pour une page envoyée seulement par courriel ; `isIndexableAt()` dit à un plan du site s'il
la liste. La campagne est le nom sous lequel les mesures d'audience de l'application, comme `phil/analytics-bundle`,
comptent les visites. `withSections()` donne la même page avec d'autres sections, dans leur nouvel ordre. Les objets
sont immuables.

## Le calendrier

Un `Schedule` a une publication facultative et une expiration facultative : la page est `Scheduled` avant la première,
`Live` à partir d'elle, et `Expired` à partir de la seconde. Une page expire après sa publication.

## Le format JSON

`LandingPageJson::encode()` écrit une page en JSON, et `decode()` en lit une, sous la forme qu'envoie l'administration
et que garde un dépôt :

```json
{"slug":"launch","title":"Launch","sections":[{"kind":"hero","headline":"New","action":{"label":"Register","href":"#register"}}],"expiresAt":"2027-03-01T00:00:00-05:00","afterExpiry":"/"}
```

Une section nomme son genre (`kind`) : `hero`, `proof`, `benefits`, `call-to-action`, `faq` ou `form` ; ses champs sont
les propriétés de sa classe. Un moment est une date et une heure avec leur décalage, jamais lues dans le fuseau du
serveur. Un champ que le format ne connaît pas est refusé plutôt qu'ignoré, pour qu'un champ mal tapé ne perde jamais
ce que l'administration a écrit ; chaque refus est une `InvalidLandingPage` qui dit pourquoi.

## Les limites

`Limits` borne les sections d'une page (40), les éléments d'une section (50), les octets d'un texte (10 000) et les
octets d'un document (512 Kio). `LandingPageJson` les vérifie à chaque page qu'il lit ou écrit ; une liste est comptée
avant que ses éléments soient lus.

## Répondre à une visite

`LandingPageResolver::resolve()` trouve la page dans le `LandingPageStore` et répond selon son calendrier, au moment de
l'horloge :

| Page | `status` | Donne |
|---|---|---|
| En ligne | 200 | `page` |
| Inconnue, ou pas encore publiée | 404 | — |
| Expirée, avec une adresse après expiration | 302 | `location` |
| Expirée, sans adresse | 410 | — |

La redirection est temporaire, pour qu'une campagne prolongée ou reprise retrouve son adresse. Avec `preview: true`,
pour un administrateur, la page est montrée quel que soit son état.

## Le rendu

`LandingPageRenderer::render()` écrit une page en HTML simple pour la mise en page du site :

- `body` est un `<article>` de `<section>`, chacune avec une classe du thème : `landing-page`, `landing-hero`,
  `landing-proof`, `landing-benefits`, `landing-call-to-action`, `landing-faq`, `landing-form`, et `landing-title`,
  `landing-lead`, `landing-action` et `landing-role` à l'intérieur ; `classPrefix` change `landing` ;
- le seul `<h1>` de la page est le titre principal d'un héros qui l'ouvre, sinon son titre ; une image en haut de page
  se charge tout de suite, toute autre à l'approche du visiteur ;
- les réponses sont repliées dans `<details>`, sans JavaScript, et la page n'ajoute ni script ni style en ligne ;
- `head` porte le `<title>`, la description et, pour une page tenue hors des moteurs,
  `<meta name="robots" content="noindex">` ;
- `headers` porte `X-Robots-Tag: noindex` pour une page tenue hors des moteurs.

Chaque texte est échappé. Une section formulaire demande au `FormEmbedder` le HTML du formulaire ; sans lui, le rendu
lève `FormsUnavailable` plutôt que de montrer une campagne sans son formulaire.
