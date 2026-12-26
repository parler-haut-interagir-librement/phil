<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Web;

/**
 * The files a theme is downloaded as.
 */
enum ThemeFile: string
{
    case Css = 'css';
    case Dtcg = 'dtcg';
    case Shadcn = 'shadcn';

    public function filename(): string
    {
        return match ($this) {
            self::Css => 'theme.css',
            self::Dtcg => 'theme.tokens.json',
            self::Shadcn => 'theme.shadcn.css',
        };
    }

    public function mediaType(): string
    {
        return self::Dtcg === $this ? 'application/json' : 'text/css; charset=UTF-8';
    }
}
