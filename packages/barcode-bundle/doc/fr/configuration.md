<!-- phil-dev source-sha256=9c7af6e82d811bc0ec295829eac361d15bfbd6e839719ee0901ba4eca91bcc80 -->
# Configuration

La configuration du bundle se trouve sous `phil_barcode` :

```yaml
# config/packages/phil_barcode.yaml
phil_barcode:
    render:
        module_width: 0.33
        bar_height: ~
        quiet_zone: ~
        text: true
        font_size: ~
        dark: '#000000'
        light: '#ffffff'
    scanner:
        prefix: ''
        suffix: ''
        group_separator: ''
        suffix_key: Enter
        camera: true
```

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `render.module_width` | `0.33` | La largeur de la barre la plus étroite, de 0,1 à 2 mm ; 0,33 mm est le nominal de l'EAN. |
| `render.bar_height` | `null` | La hauteur des barres, de 2 à 200 mm ; null pour le minimum qu'exige la norme de la symbologie. |
| `render.quiet_zone` | `null` | Les modules clairs de chaque côté, de 0 à 50 ; null pour la norme de la symbologie. |
| `render.text` | `true` | Si la légende est dessinée. |
| `render.font_size` | `null` | La hauteur de la légende, de 1 à 20 mm ; null pour huit modules. |
| `render.dark`, `render.light` | `#000000`, `#ffffff` | Les couleurs des barres et du fond, `#rrggbb`. |
| `scanner.prefix` | `''` | Ce que les lecteurs à main tapent avant chaque code, 16 octets au plus ; retiré côté serveur et dans le champ de lecture. |
| `scanner.suffix` | `''` | Ce qu'ils tapent après chaque code quand son texte atteint le serveur, 16 octets au plus, comme `"\r"`. |
| `scanner.group_separator` | `''` | Ce qu'ils tapent pour le séparateur de groupe des données GS1 quand ils ne peuvent pas taper l'octet 0x1D : 1 à 4 caractères qui ne sont ni des chiffres ni des lettres ; vide quand ils le peuvent. |
| `scanner.suffix_key` | `Enter` | La touche qu'ils pressent après chaque code dans le champ de lecture : `Enter` ou `Tab`. |
| `scanner.camera` | `true` | Si le champ de lecture offre la caméra, là où l'API Barcode Detection du navigateur lit les codes. |
