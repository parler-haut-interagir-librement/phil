<?php

declare(strict_types=1);

namespace Phil\Bench\Worker;

/*
 * The process IsolatedWorker starts: the bootstrap of the project and the file of the answer as arguments, the request on
 * the standard input.
 */

(static function (string $bootstrap, string $answerFile): void {
    // The project may not autoload this package, when it is installed apart in vendor-bin. Its own dependencies stay out of
    // the process: they could be other versions than those of the project.
    spl_autoload_register(static function (string $class): void {
        $file = \dirname(__DIR__).'/src/'.strtr(substr($class, \strlen('Phil\\Bench\\')), '\\', '/').'.php';

        if (str_starts_with($class, 'Phil\\Bench\\') && is_file($file)) {
            require $file;
        }
    });

    $request = Message::decode((string) stream_get_contents(\STDIN));

    // What a benchmark prints is dropped here, before it costs a write to the pipe.
    ob_start(static fn (): string => '', 4096);

    require $bootstrap;

    file_put_contents($answerFile, new RequestHandler(new InProcessWorker())->handle($request));
})(...\array_slice($argv ?? [], 1, 2));
