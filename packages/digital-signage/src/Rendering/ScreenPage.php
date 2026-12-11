<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Rendering;

use DateTimeImmutable;
use Phil\DigitalSignage\Announcement\Announcement;
use Phil\DigitalSignage\Coverage\Post;
use Phil\DigitalSignage\Coverage\PostStatus;
use Phil\DigitalSignage\Programme\RoomNow;
use Phil\DigitalSignage\Programme\Talk;
use Phil\DigitalSignage\Screen\Snapshot;
use Phil\DigitalSignage\Screen\Zone;

/**
 * Writes the `<main>` of a screen's page from its snapshot, every text escaped, for the application's full-screen
 * layout: the zones in the screen's order, or an urgent announcement alone.
 *
 * The element carries the `phil--digital-signage--screen` Stimulus controller, which reloads the page when the
 * snapshot is due or an update arrives, ticks the clock, and shows when the page was last updated once the screen has
 * gone without a fresh page for too long — the service worker of phil/pwa-bundle keeping the last page meanwhile.
 */
final readonly class ScreenPage
{
    private const string CONTROLLER = 'phil--digital-signage--screen';

    public function __construct(
        private ScreenTexts $texts = new ScreenTexts(),
    ) {
    }

    /**
     * @param ?string $updatesUrl the address of the stream of updates to subscribe to, such as
     *                            MercureScreenUpdates::subscribeUrl(); the page only follows its refresh time without it
     */
    public function render(Snapshot $snapshot, ?string $updatesUrl = null): string
    {
        $values = [
            'version' => $snapshot->version,
            'generated-at' => $snapshot->generatedAt->format(\DATE_ATOM),
            'refresh-at' => $snapshot->refreshAt->format(\DATE_ATOM),
            'time-zone' => $snapshot->screen->timeZone->getName(),
            'language' => $this->texts->language,
            'updates-url' => $updatesUrl ?? '',
        ];
        $attributes = '';

        foreach ($values as $name => $value) {
            $attributes .= ' data-'.self::CONTROLLER.'-'.$name.'-value="'.$this->escape($value).'"';
        }

        $status = '<p class="phil-signage-status" role="status" data-'.self::CONTROLLER.'-target="status" data-template="'
            .$this->escape($this->texts->lastUpdated).'" hidden></p>';

        if ($snapshot->takeover instanceof Announcement) {
            $zones = '<section class="phil-signage-takeover" role="alert"><p>'.$this->escape($snapshot->takeover->text).'</p></section>';
        } else {
            $zones = implode('', array_map(fn (Zone $zone): string => $this->zone($zone, $snapshot), $snapshot->screen->zones));
        }

        return '<main class="phil-signage-screen" data-screen="'.$this->escape($snapshot->screen->id).'" data-controller="'.self::CONTROLLER.'"'
            .$attributes.'>'.$status.$zones.'</main>';
    }

    private function zone(Zone $zone, Snapshot $snapshot): string
    {
        $body = match ($zone) {
            Zone::Clock => '<time class="phil-signage-clock" data-'.self::CONTROLLER.'-target="clock" datetime="'
                .$this->escape($snapshot->generatedAt->format(\DATE_ATOM)).'">'.$this->time($snapshot, $snapshot->generatedAt).'</time>',
            Zone::Programme => $this->heading($this->texts->programme)
                .$this->list(array_map(fn (RoomNow $room): string => $this->room($snapshot, $room), $snapshot->rooms), $this->texts->nothingNow),
            Zone::OnDuty => $this->heading($this->texts->onDuty)
                .$this->list(array_map(fn (Post $post): string => $this->onDuty($snapshot, $post), $snapshot->coverage->underWay ?? []), $this->texts->nobodyOnDuty),
            Zone::MissingShifts => $this->heading($this->texts->missingShifts)
                .$this->list(array_map(fn (Post $post): string => $this->missing($snapshot, $post), $snapshot->coverage->missing ?? []), $this->texts->nothingMissing),
            Zone::Announcements => $this->heading($this->texts->announcements)
                .$this->list(array_map(fn (Announcement $announcement): string => '<li>'.$this->escape($announcement->text).'</li>', $snapshot->announcements), ''),
        };
        $label = Zone::Clock === $zone ? ' aria-label="'.$this->escape($this->texts->clock).'"' : '';

        return '<section class="phil-signage-zone phil-signage-zone--'.$zone->value.'"'.$label.'>'.$body.'</section>';
    }

    private function room(Snapshot $snapshot, RoomNow $room): string
    {
        return '<li class="phil-signage-room"><h3>'.$this->escape($room->room).'</h3>'
            .$this->talk($snapshot, 'now', $this->texts->now, $room->current, $this->texts->nothingNow)
            .$this->talk($snapshot, 'next', $this->texts->next, $room->next, $this->texts->nothingNext)
            .'</li>';
    }

    private function talk(Snapshot $snapshot, string $class, string $label, ?Talk $talk, string $nothing): string
    {
        $content = $talk instanceof Talk ? $this->span($snapshot, $talk->startsAt, $talk->endsAt)
            .' <span class="phil-signage-title">'.$this->escape($talk->title).'</span>'
            .([] === $talk->speakers ? '' : ' <span class="phil-signage-speakers">'.$this->escape(implode(', ', $talk->speakers)).'</span>') : $this->escape($nothing);

        return '<p class="phil-signage-'.$class.'"><strong>'.$this->escape($label).'</strong> '.$content.'</p>';
    }

    private function onDuty(Snapshot $snapshot, Post $post): string
    {
        $places = strtr($this->texts->filledPlaces, ['{filled}' => $post->filled, '{capacity}' => $post->capacity]);
        $names = [] === $post->onDuty ? '' : ' <span class="phil-signage-names">'.$this->escape(implode(', ', $post->onDuty)).'</span>';

        return '<li class="phil-signage-post phil-signage-post--'.$post->status()->value.'">'.$this->post($snapshot, $post)
            .' <span class="phil-signage-places">'.$this->escape($places).'</span>'.$names.'</li>';
    }

    private function missing(Snapshot $snapshot, Post $post): string
    {
        $critical = PostStatus::Critical === $post->status() ? ' <strong class="phil-signage-critical">'.$this->escape($this->texts->critical).'</strong>' : '';

        return '<li class="phil-signage-post phil-signage-post--'.$post->status()->value.'">'.$this->post($snapshot, $post).$critical
            .' <span class="phil-signage-places">'.$this->escape(strtr($this->texts->missingPlaces, ['{count}' => $post->missing()])).'</span></li>';
    }

    private function post(Snapshot $snapshot, Post $post): string
    {
        return $this->span($snapshot, $post->startsAt, $post->endsAt).' <span class="phil-signage-title">'.$this->escape($post->title).'</span>'
            .('' === $post->location ? '' : ' <span class="phil-signage-location">'.$this->escape($post->location).'</span>');
    }

    private function span(Snapshot $snapshot, DateTimeImmutable $start, DateTimeImmutable $end): string
    {
        return '<time datetime="'.$this->escape($start->format(\DATE_ATOM)).'">'.$this->time($snapshot, $start).'</time>–<time datetime="'
            .$this->escape($end->format(\DATE_ATOM)).'">'.$this->time($snapshot, $end).'</time>';
    }

    private function time(Snapshot $snapshot, DateTimeImmutable $instant): string
    {
        return $this->escape($instant->setTimezone($snapshot->screen->timeZone)->format($this->texts->timeFormat));
    }

    private function heading(string $text): string
    {
        return '<h2>'.$this->escape($text).'</h2>';
    }

    /**
     * @param list<string> $items
     */
    private function list(array $items, string $empty): string
    {
        if ([] === $items) {
            return '' === $empty ? '' : '<p class="phil-signage-empty">'.$this->escape($empty).'</p>';
        }

        return '<ul>'.implode('', $items).'</ul>';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
