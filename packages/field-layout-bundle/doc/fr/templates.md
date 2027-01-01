<!-- phil-dev source-sha256=0ef7773261cfa5fb1f3144e9d13d923a9b93657e3d91ce65b81a13589dd4eede -->
# Gabarits

Avec TwigBundle, le bundle ajoute son thème de formulaire, `@PhilFieldLayout/form/theme.html.twig`, à
`twig.form_themes`. Le formulaire se rend par `{{ form(form) }}` ou par `form_start`, `form_widget` et `form_end`
comme tout formulaire.

## Balisage

```html
<form data-controller="phil--field-layout-bundle--lock phil--form-logic--logic"
      data-phil--form-logic--logic-steps-value="[…]">
    <div id="course">
        <fieldset id="course-tab-general" data-field-layout-tab="general">
            <legend>General</legend>
            <div data-field-layout-row>
                <div data-field-layout-handle="title" data-form-logic-field="title" data-field-layout-width="4"
                     data-field-layout-state="editable">
                    <label for="course_title">Course title</label>
                    <input id="course_title" name="course[title]" aria-describedby="course_title-tip">
                    <p id="course_title-tip" data-field-layout-tip>Shown in the catalogue.</p>
                </div>
            </div>
        </fieldset>
    </div>
</form>
```

| Élément | Ce qu'il porte |
|---|---|
| `fieldset[data-field-layout-tab]` | Un onglet, son libellé comme légende, son id celui du formulaire, `-tab-`, puis le nom de l'onglet. |
| `[data-field-layout-row]` | Une rangée de quarts. |
| `[data-field-layout-handle]` | Un placement : sa poignée, sa largeur en quarts (`data-field-layout-width`, 1 à 4), son état (`editable`, `read_only` ou `hidden`), et `hidden` s'il est caché. |
| `[data-field-layout-tip]`, `[data-field-layout-warning]` | L'astuce et l'avertissement du placement, après son aide. |

Les libellés des onglets, et le libellé, la consigne, l'astuce et l'avertissement de chaque placement, sont traduits dans
le domaine de traduction du formulaire, sauf s'il vaut `false`. Un placement en lecture seule rend son widget avec
`readonly`, `aria-readonly="true"` et `data-field-layout-locked`. Le widget est décrit par son aide, ses erreurs, son
astuce et son avertissement, dans cet ordre, par `aria-describedby`.

La rangée de chaque placement est le bloc `phil_field_layout_entry_row` du bundle, son widget celui du champ. Un thème
de l'application surcharge `phil_field_layout_widget`, pour montrer les onglets en onglets avec la recette d'onglets du
kit UX par exemple, ou `phil_field_layout_entry_row`.

## Styles

Le thème n'écrit aucune classe : les rangées et les largeurs sont des attributs de données qu'une feuille de style lit.
Une grille de quatre colonnes les dispose :

```css
[data-field-layout-row] {
    display: grid;
    gap: var(--phil-space-md, 1rem);
    grid-template-columns: repeat(4, minmax(0, 1fr));
}

[data-field-layout-width="1"] { grid-column: span 1; }
[data-field-layout-width="2"] { grid-column: span 2; }
[data-field-layout-width="3"] { grid-column: span 3; }
[data-field-layout-width="4"] { grid-column: span 4; }

@media (width < 40rem) {
    [data-field-layout-handle] { grid-column: 1 / -1; }
}
```

## Accessibilité

Chaque onglet est un `fieldset` avec sa `legend`, lu comme un groupe. Un placement caché porte l'attribut `hidden` et ses
contrôles sont désactivés par le contrôleur de logique, pour que les technologies d'assistance le sautent et que le
navigateur n'en envoie rien. Un placement en lecture seule reste atteignable au clavier et lisible, annoncé en lecture
seule, sa valeur affichée : un texte est `readonly`, et le contrôleur de verrouillage empêche une case à cocher, un
bouton radio ou une liste déroulante de changer sans les désactiver.
