<!-- phil-dev source-sha256=642540a128a7dd15d231b03e71362bfd6ce200e3916c2ee92f730219406d7bbe -->
# Utilisation

## Décrire ce qui est montré

Écrivez un `PreviewTarget` pour chaque sorte de contenu. Il s'enregistre de lui-même quand
l'autoconfiguration de vos services est active.

```php
use App\Entity\Article;
use App\Form\ArticleType;
use App\Repository\ArticleRepository;
use Phil\LivePreviewBundle\Application\Contract\PreviewTarget;
use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

final readonly class ArticlePreview implements PreviewTarget
{
    public function __construct(
        private ArticleRepository $articles,
        private FormFactoryInterface $forms,
        private Environment $twig,
    ) {
    }

    public function name(): string
    {
        return 'article';
    }

    public function modes(): array
    {
        return [
            new PreviewMode('page', new TranslatableMessage('article.preview.page')),
            new PreviewMode('card', new TranslatableMessage('article.preview.card'), checked: false),
        ];
    }

    public function subject(?string $id): ?object
    {
        return null === $id ? new Article() : $this->articles->find($id);
    }

    public function render(object $subject, PreviewRequest $request): PreviewPage
    {
        \assert($subject instanceof Article);
        $article = clone $subject;
        $this->forms->create(ArticleType::class, $article, ['csrf_protection' => false])
            ->submit($request->form('article'));

        return new PreviewPage($this->twig->render('article/'.$request->mode->name.'.html.twig', ['article' => $article]));
    }
}
```

**Rien ne doit être enregistré.** Mettez la saisie dans une copie : un `clone` partage les objets auxquels il se
réfère ; donnez donc à la classe un `__clone()` qui copie ceux que le formulaire change, ou bâtissez la page à partir
d'un objet valeur. Un objet géré par Doctrine et changé par le formulaire est enregistré au prochain `flush()`, d'où
qu'il vienne.

Le formulaire n'est pas valide pendant la frappe : rendez ce qui s'y trouve, et acceptez un titre vide. Les fichiers du
formulaire ne sont pas envoyés, et `submit()` vide leurs champs : reprenez de `$subject` ceux qui sont enregistrés. Les
mots de passe ne sont pas envoyés non plus.

Une erreur de votre gabarit répond `500` : le panneau dit que l'aperçu n'a pas été mis à jour, et garde le dernier.

## Montrer le panneau

Donnez un `id` au formulaire, et placez le panneau à côté. C'est `form_start()` qui reçoit l'`id` : `form()` l'écrirait
une seconde fois, sur l'élément à l'intérieur du formulaire.

```twig
<div class="phil-live-preview-layout">
    <div>
        {{ form_start(form, {attr: {id: 'article-form'}}) }}
        {{ form_widget(form) }}
        {{ form_end(form) }}
    </div>
    {{ live_preview_panel('article', article.id, 'article-form') }}
</div>
```

Passez `null` à la place de l'identifiant pour un nouveau contenu. Un identifiant se compose d'au plus 128 lettres,
chiffres, `.`, `:`, `_` et `-`. La classe de mise en page place les deux côte à côte sur un grand écran.

Le panneau offre les modes de la cible, les tailles de la configuration, et une fenêtre à part pour un second écran. La
page est remplacée sur place : le défilement reste où il était.

## Revenir au champ

Dans les gabarits du contenu, marquez ce qu'un champ ou un bloc du formulaire montre :

```twig
<h1{{ preview_field('article[title]') }}>{{ article.title }}</h1>
<div{{ preview_block(block.id, 'article[body]') }}>…</div>
```

Les deux écrivent un attribut `data-` pendant que le bundle rend un aperçu, et rien sur la page publiée. Un clic sur
l'élément met le focus dans le champ, ou dans le premier de ceux qui sont sous son nom quand il en a plusieurs, comme
une date ou une liste de choix. Le panneau énumère aussi les champs marqués sous forme de boutons, pour les
personnes qui n'utilisent pas de souris. `is_live_preview()` dit à un gabarit qu'il sert à un aperçu. Un
bloc tout juste ajouté n'a pas encore d'identifiant : passez `null`, et seul son champ est marqué.

**Ne mettez jamais en cache ce qui est rendu avec ces fonctions** : un fragment gardé par `{% cache %}` pendant un
aperçu porterait ses attributs, et le texte non enregistré, jusqu'à la page publiée. Désactivez ce cache quand
`is_live_preview()` est vrai.

## Suivre le panneau en JavaScript

| Événement | Sur | Détail |
|---|---|---|
| `phil--live-preview-bundle--live-preview:locate` | Le panneau | `{field, block}`, chacun pouvant être `null` ; `preventDefault()` laisse le focus où il est |
| `phil--live-preview-bundle--live-preview:rendered` | Le panneau | `{document}`, le document de l'aperçu |
| `phil-live-preview:refresh` | Le formulaire, envoyé par vous | Demande un aperçu, pour un éditeur qui n'envoie ni `input` ni `change`, ou un champ hors du formulaire |

Un éditeur de blocs écoute `locate` pour sélectionner le bloc cliqué.

## Ce qu'un aperçu ne fait pas

- Aucun script de la page ne s'exécute : un carrousel ou une carte reste tel que le serveur l'a écrit. Une page d'un
  autre site qu'elle intègre, comme un lecteur vidéo, garde ses propres scripts. Dans la fenêtre
  de l'aperçu, un clic sur elle peut mener cette fenêtre ailleurs, jamais la page du formulaire.
- Un `<turbo-stream>` est retiré, et un `<turbo-frame>` montre ce que le serveur y a écrit, sans charger son `src`. Tout
  autre élément personnalisé que la page du formulaire définit s'y exécute avec le code de cette page.
- Les liens et les formulaires de la page ne font rien.
- Une adresse relative à la page se lit à partir de l'adresse du cadre : écrivez des adresses qui commencent par `/`,
  comme le font `path()` et `asset()`.
