<?php

declare(strict_types=1);

namespace Phil\DddBundle\Infrastructure\DependencyInjection;

use Doctrine\ORM\Mapping\Entity;
use LogicException;
use ReflectionClass;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\GlobResource;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Stops the build of the container when a file of the application is not where its context holds it.
 *
 * What `phil_ddd` finds by its folder is silently missed anywhere else: a template left in `Application/`, a catalog
 * named after another context. This check names every such file instead.
 *
 * The global folders keep only what belongs to no context: `templates/` its `base.html.twig`, `layout/` and `bundles/`,
 * `assets/` the entry points at its root and `vendor/`, `translations/` nothing.
 *
 * @internal
 */
final readonly class ContextPlacement
{
    /**
     * The context that translates the messages of the bundles again, in the domains of the bundles.
     */
    private const string SHARED = 'Shared';

    public function __construct(private ContainerBuilder $builder, private string $projectDirectory)
    {
    }

    /**
     * @throws LogicException when a file is out of place
     */
    public function check(string $sourceDirectory): void
    {
        $misplaced = [];

        foreach ($this->files($sourceDirectory) as $path => $relative) {
            $misplaced[$path] = $this->expectedInSource($path, $relative);
        }

        foreach ($this->files($this->projectDirectory.'/templates', ['layout', 'bundles']) as $path => $relative) {
            $misplaced[$path] = str_ends_with($relative, '.twig') && 'base.html.twig' !== $relative ? '<Context>/Infrastructure/templates/' : null;
        }

        foreach ($this->files($this->projectDirectory.'/assets', ['vendor']) as $path => $relative) {
            $misplaced[$path] = match (true) {
                $this->isController($relative) => '<Context>/Infrastructure/assets/controllers/<context>/',
                str_ends_with($relative, '.js') && str_contains($relative, '/') => '<Context>/Infrastructure/assets/',
                default => null,
            };
        }

        foreach ($this->files($this->projectDirectory.'/translations') as $path => $relative) {
            $misplaced[$path] = str_ends_with($relative, '.yaml') ? '<Context>/Infrastructure/translations/' : null;
        }

        $misplaced = array_filter($misplaced, is_string(...));

        if ([] === $misplaced) {
            return;
        }

        $lines = [];

        foreach ($misplaced as $path => $expected) {
            $lines[] = \sprintf(' - %s: expected in %s', $this->display($path), $expected);
        }

        throw new LogicException("These files are out of the place \"phil_ddd.context_placement\" asks for:\n".implode("\n", $lines));
    }

    /**
     * Where a file of the source directory belongs, or null when it is there already, or belongs anywhere.
     */
    private function expectedInSource(string $path, string $relative): ?string
    {
        $context = str_contains($relative, '/') ? explode('/', $relative)[0] : '<Context>';
        $name = '<Context>' === $context ? '<context>' : Container::underscore($context);
        $infrastructure = $context.'/Infrastructure/';

        $folder = match (true) {
            str_ends_with($relative, '.twig') => $infrastructure.'templates/',
            $this->isController($relative) => $infrastructure.'assets/controllers/'.$name.'/',
            str_ends_with($relative, '.js') => $infrastructure.'assets/',
            str_ends_with($relative, '.yaml') => $infrastructure.'translations/',
            str_ends_with($relative, '.php') && $this->isEntity($path) => $context.'/Domain/',
            default => null,
        };

        if (null === $folder) {
            return null;
        }

        if (!str_starts_with($relative, $folder)) {
            return $folder;
        }

        if (str_ends_with($relative, '.yaml') && self::SHARED !== $context
            && 1 !== preg_match('/^'.preg_quote($name, '/').'(\+intl-icu)?\.[A-Za-z0-9_@-]+\.yaml$/D', basename($relative))) {
            return $folder.$name.'.<locale>.yaml';
        }

        return null;
    }

    /**
     * The two endings StimulusBundle reads.
     */
    private function isController(string $relative): bool
    {
        return str_ends_with($relative, '_controller.js') || str_ends_with($relative, '-controller.js');
    }

    /**
     * The attribute is read by reflection, whatever the alias of its import; only a file that names it is loaded. The
     * container then watches the class.
     */
    private function isEntity(string $path): bool
    {
        $source = (string) file_get_contents($path);

        if (!str_contains($source, 'Doctrine\\ORM\\Mapping') || !str_contains($source, 'Entity')
            || 1 !== preg_match('/^\s*namespace\s+([\w\\\\]+)\s*[;{]/m', $source, $match)) {
            return false;
        }

        $class = $this->builder->getReflectionClass($match[1].'\\'.basename($path, '.php'), false);

        return $class instanceof ReflectionClass && [] !== $class->getAttributes(Entity::class);
    }

    /**
     * The files of a folder, watched: in debug, a new one builds the container again.
     *
     * @param list<string> $except folders left out
     *
     * @return iterable<string, string> the path below the folder, by path
     */
    private function files(string $directory, array $except = []): iterable
    {
        if (!is_dir($directory)) {
            $this->builder->addResource(new FileExistenceResource($directory));

            return;
        }

        $directory = (string) realpath($directory);
        $excluded = array_fill_keys(array_map(static fn (string $folder): string => str_replace('\\', '/', $directory).'/'.$folder, $except), true);
        $resource = new GlobResource($directory, '', true, false, $excluded);
        $this->builder->addResource($resource);

        foreach ($resource as $path => $file) {
            yield $path => str_replace('\\', '/', substr($path, \strlen($directory) + 1));
        }
    }

    private function display(string $path): string
    {
        $project = realpath($this->projectDirectory).\DIRECTORY_SEPARATOR;

        return str_starts_with($path, $project) ? substr($path, \strlen($project)) : $path;
    }
}
