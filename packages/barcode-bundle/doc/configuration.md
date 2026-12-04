# Configuration

The bundle's configuration lives under `phil_barcode`:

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

| Option | Default | What it does |
|---|---|---|
| `render.module_width` | `0.33` | The width of the narrowest bar, from 0.1 to 2 mm; 0.33 mm is the EAN nominal. |
| `render.bar_height` | `null` | The height of the bars, from 2 to 200 mm; null for the least the symbology's standard asks. |
| `render.quiet_zone` | `null` | The light modules on each side, from 0 to 50; null for the symbology's standard. |
| `render.text` | `true` | Whether the legend is drawn. |
| `render.font_size` | `null` | The height of the legend, from 1 to 20 mm; null for eight modules. |
| `render.dark`, `render.light` | `#000000`, `#ffffff` | The colours of the bars and of the background, `#rrggbb`. |
| `scanner.prefix` | `''` | What the handheld scanners type before each code, 16 bytes at most; taken off on the server and in the scanner field. |
| `scanner.suffix` | `''` | What they type after each code when its text reaches the server, 16 bytes at most, such as `"\r"`. |
| `scanner.group_separator` | `''` | What they type for the group separator of GS1 data when they cannot type byte 0x1D: 1 to 4 characters that are neither digits nor letters; empty when they can. |
| `scanner.suffix_key` | `Enter` | The key they press after each code in the scanner field: `Enter` or `Tab`. |
| `scanner.camera` | `true` | Whether the scanner field offers the camera, where the browser's Barcode Detection API reads codes. |
