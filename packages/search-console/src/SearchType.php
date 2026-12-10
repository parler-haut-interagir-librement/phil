<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

/**
 * Which results a report counts: those of the web search, the image, video or news tab, Discover or Google News.
 */
enum SearchType: string
{
    case Web = 'web';
    case Image = 'image';
    case Video = 'video';
    case News = 'news';
    case Discover = 'discover';
    case GoogleNews = 'googleNews';
}
