<?php

declare(strict_types=1);

namespace Phil\FeedImport;

use Phil\Url\Url;

/**
 * A feed that announces a WebSub hub: the hub to subscribe to and the topic, the address the feed gives for itself.
 * The application subscribes, verifies the hub's requests and its signatures, then passes each feed the hub sends to
 * `FeedImporter::receive()`, and may read the source much less often.
 */
final readonly class WebSubHint
{
    public function __construct(
        public Url $hub,
        public Url $topic,
    ) {
    }
}
