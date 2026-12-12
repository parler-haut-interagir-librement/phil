# Installation

```sh
composer require phil/heatmaps
```

The package needs PHP 8.5 or later, `symfony/routing`, whose routes declare the mapped pages, and a PSR-20 clock for
`ContributionRecorder`, such as the one of `symfony/clock`. `phil/analytics-bundle`, suggested, reads the device class
and the privacy signals of a page view.
