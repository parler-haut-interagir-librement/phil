<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Infrastructure\Html;

use IntlDateFormatter;
use Phil\LiveStreamBundle\Domain\Model\LiveStream;
use Phil\LiveStreamBundle\Domain\StreamPhase;
use Phil\Url\Url;

/**
 * The block of a stream on its event page, by its phase. On the air, a third-party player is a facade: the poster the
 * site serves, a link to the platform, and a button, shown by the Stimulus controller `facade`, that puts the player
 * in place from an inert `<template>`. Nothing of the platform loads before the button is pressed; without JavaScript,
 * the link leads to the platform. An HLS playlist the site serves needs no facade: the block links to it, for the
 * application to play with the browser's own player.
 */
final readonly class FacadeHtml
{
    private const string CONTROLLER = 'phil--live-stream-bundle--facade';

    /**
     * @param string $parentHost the host of the page, which Twitch requires of the pages that embed it
     */
    public function render(LiveStream $stream, string $parentHost, ?FacadeWording $wording = null): string
    {
        $wording ??= FacadeWording::english();
        $phase = $stream->phase();
        $body = match ($phase) {
            StreamPhase::Upcoming => $this->upcoming($stream, $wording),
            StreamPhase::Live => $this->live($stream, $parentHost, $wording),
            StreamPhase::Ended => '<p>'.$this->text($wording->ended, $stream).'</p>',
            StreamPhase::Replay => \sprintf('<p><a href="%s">%s</a></p>', $this->escape((string) $stream->replay()), $this->text($wording->replay, $stream)),
        };

        return \sprintf('<div class="phil-live-stream" data-phase="%s">%s</div>', $phase->value, $body);
    }

    private function upcoming(LiveStream $stream, FacadeWording $wording): string
    {
        $start = $stream->scheduledStart;
        $formatter = new IntlDateFormatter($wording->locale, IntlDateFormatter::LONG, IntlDateFormatter::SHORT, $start->getTimezone());

        return \sprintf(
            '<p>%s <time datetime="%s">%s</time></p>',
            $this->text($wording->startsAt, $stream),
            $start->format(\DATE_RFC3339),
            $this->escape((string) $formatter->format($start)),
        );
    }

    private function live(LiveStream $stream, string $parentHost, FacadeWording $wording): string
    {
        $channel = $stream->channel;
        $link = \sprintf('<a href="%s">%s</a>', $this->escape($channel->watchUrl()), $this->text($wording->watchOn, $stream));
        $embed = $channel->embedUrl($parentHost);

        if (null === $embed) {
            return '<p>'.$link.'</p>';
        }

        $poster = $stream->poster instanceof Url ? \sprintf('<img src="%s" alt="" loading="lazy">', $this->escape((string) $stream->poster)) : '';

        return \sprintf(
            '<div data-controller="%1$s">%2$s<p>%3$s</p>'
            .'<button type="button" hidden data-%1$s-target="button" data-action="%1$s#load">%4$s</button>'
            .'<template data-%1$s-target="player"><iframe src="%5$s" title="%6$s" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></template></div>',
            self::CONTROLLER,
            $poster,
            $link,
            $this->text($wording->play, $stream),
            $this->escape($embed),
            $this->escape($stream->title),
        );
    }

    private function text(string $template, LiveStream $stream): string
    {
        return $this->escape(strtr($template, ['{title}' => $stream->title, '{platform}' => $stream->channel->platform->label()]));
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
