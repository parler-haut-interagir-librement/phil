<?php

declare(strict_types=1);

namespace Phil\Credits;

/**
 * The groups a credits page usually has, whose headings `Terms` translates. Any other group takes its own heading.
 */
enum StandardGroup: string
{
    case Direction = 'direction';
    case Design = 'design';
    case Writing = 'writing';
    case Editing = 'editing';
    case Illustration = 'illustration';
    case Cartography = 'cartography';
    case Layout = 'layout';
    case Music = 'music';
    case Sound = 'sound';
    case Voices = 'voices';
    case Programming = 'programming';
    case Accessibility = 'accessibility';
    case Consulting = 'consulting';
    case Translation = 'translation';
    case Playtesting = 'playtesting';
    case Production = 'production';
    case Publishing = 'publishing';
    case Support = 'support';
    case Thanks = 'thanks';
}
