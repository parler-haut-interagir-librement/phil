<!-- phil-dev source-sha256=afc1cee9a54d9f243ad2d100276f1eb8916eb1c2bd5e1ea125e72a3b1c7c50eb -->
# Conditions et soumissions

## Les règles

`visible_when` et `editable_when` sont des règles du sous-ensemble JsonLogic de `phil/form-logic` : comparaisons, `and`,
`or`, `!`, `in`, intervalles, `missing` et arithmétique simple, bornés en taille et en profondeur. Une règle lit des
variables par `var` :

```yaml
- { field: guest_name, visible_when: { var: bringing_guest } }
- { field: price, editable_when: { in: [{ var: role }, [editor, owner]] } }
```

## Ce qu'une règle peut lire

Une règle lit les poignées placées avant son propre emplacement, dans l'ordre de lecture — onglet après onglet,
emplacement après emplacement —, et les variables de contexte que la mise en page déclare. Une règle qui lit une poignée
ultérieure, la sienne, ou un nom qui n'est ni l'un ni l'autre est refusée à la construction de la mise en page. Une
seule passe dans l'ordre de lecture décide alors de chaque emplacement, aussi bien sur le serveur que dans le
navigateur. Une variable avec des points, comme `address.city`, est lue par son premier segment.

Les variables de contexte sont ce dont la mise en page dépend en dehors du formulaire : le fait que la personne qui
édite soit du personnel, l'état de l'enregistrement. L'application donne leurs valeurs quand elle juge une soumission ;
une variable déclarée qu'elle omet se lit comme `null`, et toute clé qu'elle donne que la mise en page ne déclare pas
est ignorée.

`FieldLayout::check()` vérifie les règles par rapport aux types des champs et des variables de contexte, tels que les
donne un `Schema` de `phil/form-logic` : une règle qui compare un choix à une valeur qu'il ne prend jamais est alors
refusée.

## Dans le navigateur

`FieldLayout::visibility()` donne les règles de visibilité sous la forme du `FormLogic` de `phil/form-logic`, dont le
contrôleur Stimulus affiche et masque les champs pendant que le formulaire se remplit ; `FieldLayout::editability()`
donne les règles de modification, par poignée, en JsonLogic, pour verrouiller les champs de la même façon. Ce que le
navigateur affiche est une commodité : le serveur décide.

## Sur le serveur

`LayoutJudge::judge($layout, $submitted, $stored, $context)` décide d'une soumission, emplacement par emplacement dans
l'ordre de lecture, et donne une `Decision` :

| L'emplacement | Son état | Validé et écrit | Les règles suivantes lisent |
|---|---|---|---|
| Affiché et modifiable, sa poignée soumise | `PlacementState::Editable` | Oui, la valeur soumise | La valeur soumise |
| Affiché et modifiable, sa poignée omise | `PlacementState::Editable` | Non | La valeur enregistrée |
| Affiché, non modifiable | `PlacementState::ReadOnly` | Non, quoi qu'on ait soumis | La valeur enregistrée |
| Masqué | `PlacementState::Hidden` | Non | `null` |
| Masqué, toujours sauvegardé et modifiable, sa poignée soumise | `PlacementState::Hidden` | Oui, la valeur soumise | `null` |

`Decision::$values` contient les valeurs à écrire, par poignée, et rien d'autre de la soumission : une clé qui n'est la
poignée d'aucun emplacement de la mise en page est écartée. `Decision::validated()` énumère les mêmes poignées : rien
n'est écrit sans être validé, et rien n'est validé que la personne ne pouvait voir et modifier, sauf un emplacement
toujours sauvegardé. `state()`, `isVisible()`, `isEditable()`, `hidden()` et `readOnly()` disent le reste.

Un formulaire Symfony soumet chaque enfant, vide ou non, si bien qu'une application qui passe les données du formulaire
valide chaque emplacement modifiable. Un emplacement masqué se lit comme `null` pour les règles qui le suivent, comme
dans le navigateur, quelle que soit sa valeur enregistrée.
