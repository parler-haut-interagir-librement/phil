# Installation

```sh
composer require phil/landing-pages
```

The package needs PHP 8.5 or later and a PSR-20 clock for `LandingPageResolver`, such as the one of `symfony/clock`.
To show the site's forms in a form section, give the renderer a `FormEmbedder`, such as one that renders a form of
`phil/forms-bundle`.
