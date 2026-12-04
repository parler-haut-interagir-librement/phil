<!-- phil-dev source-sha256=7857947074db2a6cfbb57ad89b654e6b2e222681425c3bf5d72c16902ed67f67 -->
# Champ de lecture

`barcode_scanner()` produit le rendu du champ que remplit un lecteur à main ou la caméra :

```twig
{{ barcode_scanner('code', {label: 'Scan an article'|trans, submit: true}) }}
```

```html
<div class="phil-barcode-scanner" data-controller="phil--barcode-bundle--scanner" …>
    <label for="code">Scan an article</label>
    <input type="text" id="code" name="code" autocomplete="off" aria-describedby="code-status" …>
    <button type="button" hidden aria-pressed="false" …>Scan with the camera</button>
    <p id="code-status" role="status" aria-live="polite" …></p>
</div>
```

| Option | Valeur par défaut | Ce qu'elle règle |
|---|---|---|
| `id` | le nom du champ | L'identifiant du champ, et avec `-status` celui de la région dynamique. |
| `label` | `Scan a code` | L'étiquette du champ. |
| `submit` | `false` | Si un code lu envoie le formulaire. |
| `camera` | `scanner.camera` de la configuration | Si la caméra peut être offerte. |
| `announcement` | `Code read: %code%` | Ce que dit la région dynamique, `%code%` valant pour le code. |
| `camera_error` | `The camera could not be opened.` | Ce qu'elle dit quand la caméra est refusée. |
| `start_label`, `stop_label` | `Scan with the camera`, `Stop the camera` | Le texte du bouton de la caméra. |

Les textes sont donnés dans la langue de l'application, avec `|trans`. Le préfixe, le substitut du séparateur de groupe
et la touche de suffixe viennent de la configuration.

## Comment un code est lu

- **Un lecteur à main** tape le code dans le champ comme le fait un clavier, puis Entrée, ou Tab quand
  `scanner.suffix_key` le dit. Une personne peut taper un code de la même façon. Une touche pressée pendant qu'une
  méthode de saisie compose est laissée de côté.
- **La caméra** : là où le navigateur offre l'API Barcode Detection et une caméra, le contrôleur demande au détecteur
  les formats qu'il prend en charge parmi EAN-13, EAN-8, UPC-A, UPC-E, Code 128, code QR et Data Matrix, et affiche le
  bouton de la caméra. Le bouton filme avec la caméra arrière jusqu'à ce qu'un code soit vu ; le bouton de nouveau, ou
  Échap, l'arrête. Ailleurs, le bouton reste caché et le champ fonctionne avec un lecteur seul.

Dans les deux cas, le code, son préfixe retiré et son substitut redevenu le séparateur de groupe, 512 caractères au
plus, est placé dans le champ, annoncé dans la région dynamique, et émis comme `phil--barcode-bundle--scanner:scanned`
avec `{code, source, symbology}` : `source` vaut `keyboard` ou `camera`, `symbology` est la symbologie de phil/barcode
que le détecteur a vue, null pour un code à deux dimensions ou un clavier. Le formulaire est envoyé quand `submit` est
réglé. Un échec de la caméra ou du détecteur émet `failed`.

Côté serveur, `Barcodes::read()` lit la valeur du champ avec le lecteur configuré, et le `VariableMeasureReader` de
phil/barcode lit le prix ou le poids d'un code de magasin.

## Accessibilité

Le champ a son étiquette et est décrit par la région dynamique, qui annonce poliment chaque code. Le bouton de la
caméra est un vrai bouton, son état donné par `aria-pressed` ; la vidéo est cachée aux technologies d'assistance. Le
focus reste dans le champ, ou y revient, après la lecture d'un code ou l'arrêt de la caméra. Tout fonctionne au clavier.
