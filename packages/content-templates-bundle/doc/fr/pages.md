<!-- phil-dev source-sha256=a5cca377ecd9553cddbb1e1b32cbf53c6b62ef98a3610bbf0875a552cca1f49d -->
# Choisir un gabarit

La page `phil_content_templates_choose`, à `/{purpose}`, liste les gabarits globaux d'un usage ;
`phil_content_templates_choose_in`, à `/{purpose}/{type}/{id}`, les gabarits d'un conteneur puis les globaux. L'usage
est `content`, `support-reply` ou `moderation-reply` :

| Chemin, sous le préfixe | Liste |
|---|---|
| `/content` | Les gabarits globaux de nouveau contenu. |
| `/content/book/42` | Les gabarits du livre 42, puis les globaux. |
| `/support-reply/queue/billing` | Les réponses types de la file de facturation, puis les globales. |

La page est un GET : elle ne change rien. Un usage inconnu, ou un conteneur dont la librairie refuse le type ou
l'identifiant, donne une 404.

## Qui peut choisir

La page demande au voteur de l'application l'attribut `PHIL_CONTENT_TEMPLATES_CHOOSE` sur la `Scope` — le conteneur,
ou la portée globale —, et refuse par une 403 quand il n'est pas accordé. Sans voteur qui l'accorde, la page est
fermée :

```php
final class TemplateVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return ChooseController::ATTRIBUTE === $attribute && $subject instanceof Scope;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $subject->isGlobal() || $this->books->canWrite($token->getUser(), $subject->id);
    }
}
```

## Côte à côte

Les gabarits sont listés comme la librairie les propose : ceux du conteneur d'abord, puis les globaux, chaque groupe
par libellé. Le gabarit par défaut est marqué. Un gabarit est choisi — celui que nomme `?template=` quand il est
proposé là, sinon celui par défaut, sinon le premier — et montré à côté de la liste :

- son aperçu, par `TemplateRenderer::preview()` : chaque champ écrit comme son libellé entre crochets, chaque variable
  que l'application ne donne pas comme son chemin entre crochets, `{{ today }}` dans le fuseau de `chooser.timezone`,
  dans la langue de la requête ;
- ses champs, chacun avec sa consigne, les obligatoires marqués ;
- ses questions guides, jamais écrites dans le contenu.

L'aperçu est le texte du gabarit, montré comme du texte : Markdown, HTML et UJO ne sont jamais rendus sur cette page,
pour qu'un gabarit n'y lance jamais de script.

## Employer le gabarit choisi

Avec `chooser.use_route`, la page renvoie à la route de l'application, qui reçoit `template`, `purpose`, `type` et
`id` ; l'application remplit alors le gabarit par `TemplateLibrary::use()` dans son propre formulaire. Sans elle, la
page ne montre aucun lien.

## Remplacer la page

La page étend `chooser.layout`, qui définit les blocs `title` et `content_templates`. Les gabarits Twig du bundle,
`@PhilContentTemplates/layout.html.twig` et `@PhilContentTemplates/choose.html.twig`, se remplacent dans
`templates/bundles/PhilContentTemplatesBundle/`. Dans le second, `preview` est le texte montré et `preview_lang` la langue
de l'aperçu, ou `null` quand le texte sert pour toutes les langues : écrivez-la dans le `lang` de son élément. Les
textes de la page sont dans le domaine de traduction `phil_content_templates`, en anglais et en français.
