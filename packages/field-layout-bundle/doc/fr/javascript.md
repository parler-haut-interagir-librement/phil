<!-- phil-dev source-sha256=d31867ec1d65809e1fcbee88d8ad686cc40f23f5751276cb9e1c7b2ae857c585 -->
# JavaScript

Quand le formulaire racine a des conditions, le formulaire écrit deux contrôleurs sur son élément, servis comme le dit
l'[Installation](installation.md#les-contrôleurs-stimulus) :

```html
<form data-controller="phil--field-layout-bundle--lock phil--form-logic--logic"
      data-phil--form-logic--logic-steps-value="[…]">
```

## Le contrôleur de logique

Les étapes sont celles de `phil/form-logic`, bâties par `BrowserRules` à partir de la mise en page, dans l'ordre de
lecture : pour chaque placement, son éditabilité comme variable calculée de type `boolean` nommée `@editable:` suivi de
sa poignée, puis sa visibilité comme condition de champ. Le contrôleur de logique montre et cache chaque enveloppe
`[data-form-logic-field]` à mesure que le formulaire se remplit, désactive les contrôles d'une enveloppe cachée pour que
le navigateur ne les envoie pas, et diffuse ce qu'il a calculé. Les variables de contexte sont écrites dedans, comme le
dit [Contexte](context.md#dans-le-navigateur).

Le contrôleur lit un contrôle par le nom auquel il répond : `course[title]` comme `title`. Le formulaire de mise en page
est alors le formulaire racine, ou un formulaire dont les enfants sont nommés à un seul niveau ; un widget de plusieurs
contrôles, une date en trois listes par exemple, est lu par chacun de ses propres noms, et une condition sur lui le lit
mieux en un seul contrôle.

## Le contrôleur de verrouillage

Le contrôleur de verrouillage écoute l'événement `change` du contrôleur de logique. Pour chaque
`[data-field-layout-handle]` dont il a calculé la variable `@editable:<handle>`, il verrouille le placement quand la
variable n'est pas vraie et le déverrouille autrement :

- un contrôle verrouillé reprend la valeur avec laquelle il a été rendu, la valeur stockée, comme le serveur la garde ;
  une valeur remise fait juger de nouveau le contrôleur de logique ;
- un texte est `readonly` ; une case à cocher, un bouton radio ou une liste déroulante ignore les clics et les touches
  qui le changeraient, les touches `Tab`, `Shift` et `Escape` mises à part ;
- chaque contrôle verrouillé est marqué `aria-readonly="true"` et `data-field-layout-locked`.

Il diffuse `phil--field-layout-bundle--lock:change`, avec les poignées verrouillées dans `detail.locked`. Un formulaire
dont les placements n'ont aucune condition d'éditabilité reçoit le seul contrôleur de logique, et un formulaire sans
aucune condition ni l'un ni l'autre.

Un formulaire de mise en page imbriqué n'écrit rien sur le formulaire de la page : sa vue donne les attributs dans
`field_layout_attr`, que l'application écrit sur son propre élément de formulaire :

```twig
{{ form_start(form, {attr: form.layout.vars.field_layout_attr}) }}
```
