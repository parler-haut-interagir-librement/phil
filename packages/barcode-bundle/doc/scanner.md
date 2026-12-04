# Scanner field

`barcode_scanner()` renders the field a handheld scanner or the camera fills:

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

| Option | Default | What it sets |
|---|---|---|
| `id` | the field's name | The field's identifier, and with `-status` the live region's. |
| `label` | `Scan a code` | The label of the field. |
| `submit` | `false` | Whether a code read sends the form. |
| `camera` | the configuration's `scanner.camera` | Whether the camera may be offered. |
| `announcement` | `Code read: %code%` | What the live region says, `%code%` standing for the code. |
| `camera_error` | `The camera could not be opened.` | What it says when the camera is refused. |
| `start_label`, `stop_label` | `Scan with the camera`, `Stop the camera` | The camera button's text. |

The texts are given in the application's language, with `|trans`. The prefix, the stand-in for the group separator and
the suffix key come from the configuration.

## How a code is read

- **A handheld scanner** types the code in the field as a keyboard does, then Enter, or Tab when `scanner.suffix_key`
  says so. A person may type a code the same way. A key pressed while an input method composes is left alone.
- **The camera**: where the browser offers the Barcode Detection API and a camera, the controller asks the detector for
  the formats it supports among EAN-13, EAN-8, UPC-A, UPC-E, Code 128, QR code and Data Matrix, and shows the camera
  button. The button films with the back camera until a code is seen; the button again, or Escape, stops it. Elsewhere
  the button stays hidden and the field works with a scanner alone.

Either way the code, its prefix taken off and its stand-in made the group separator, 512 characters at most, is put in
the field, announced in the live region, and dispatched as `phil--barcode-bundle--scanner:scanned` with
`{code, source, symbology}`: `source` is `keyboard` or `camera`, `symbology` the symbology of phil/barcode the detector
saw, null for a two-dimensional code or a keyboard. The form is sent when `submit` is set. A failure of the camera or
the detector dispatches `failed`.

On the server, `Barcodes::read()` reads the field's value with the configured scanner, and phil/barcode's
`VariableMeasureReader` reads the price or weight of a store code.

## Accessibility

The field has its label and is described by the live region, which announces each code politely. The camera button is
a real button, its state given by `aria-pressed`; the film is hidden from assistive technology. Focus stays in, or comes
back to, the field after a code is read or the camera stopped. Everything works from the keyboard.
