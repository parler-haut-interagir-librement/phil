# Installation

```sh
composer require phil/live-stream-bundle
```

The Flex recipe registers `Phil\LiveStreamBundle\PhilLiveStreamBundle` and writes
`config/packages/phil_live_stream.yaml` with its two options. Without Flex, register the bundle in
`config/bundles.php`:

```php
Phil\LiveStreamBundle\PhilLiveStreamBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later, with the intl and mbstring extensions, and Symfony 8.2 or later.

## The services it needs

`StatusRefresher` reads the time from the `clock` service and asks Owncast through the `http_client` service:

```yaml
# config/packages/framework.yaml
framework:
    http_client: ~
```

A container that has neither still builds, as long as nothing uses the status check. The events go to the
`event_dispatcher` service when there is one.

## The Stimulus controller

The facade's button is shown and handled by the controller `facade` of `assets/package.json`, registered as
`phil--live-stream-bundle--facade` by Symfony UX's StimulusBundle with AssetMapper or Webpack Encore. Without it, the
block still holds the link to the platform.
