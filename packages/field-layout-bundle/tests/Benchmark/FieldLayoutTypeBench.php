<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayoutBundle\Application\LayoutContext;
use Phil\FieldLayoutBundle\Application\Layouts;
use Phil\FieldLayoutBundle\Infrastructure\Form\FieldLayoutType;
use Phil\FieldLayoutBundle\Infrastructure\Layout\FileLayoutSource;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Yaml\Yaml;

/**
 * The paths of an edit page: a layout of a hundred placements — five tabs, a third shown under a condition, a third
 * locked under one — read from its YAML text, read again from the cache of a worker, its form built and rendered to a
 * view, and its form built and submitted.
 */
#[Groups('field-layout-bundle')]
final readonly class FieldLayoutTypeBench
{
    private FileLayoutSource $files;

    private FileLayoutSource $cached;

    private string $yaml;

    private FormFactoryInterface $factory;

    /** @var array<string, mixed> */
    private array $options;

    /** @var array<string, string> */
    private array $submitted;

    public function __construct()
    {
        $tabs = [];
        $fields = [];
        $submitted = [];

        for ($tab = 0; $tab < 5; ++$tab) {
            $placements = [];

            for ($i = 0; $i < 20; ++$i) {
                $handle = \sprintf('f%d_%d', $tab, $i);
                $placement = ['field' => $handle, 'width' => 1 + $i % 4];

                if (1 === $i % 3 && $i > 0) {
                    $placement['visible_when'] = ['!!' => [['var' => \sprintf('f%d_%d', $tab, $i - 1)]]];
                } elseif (2 === $i % 3) {
                    $placement['editable_when'] = ['var' => 'is_staff'];
                }

                $placements[] = $placement;
                $fields[$handle] = TextType::class;
                $submitted[$handle] = 'value '.$i;
            }

            $tabs[] = ['name' => 'tab'.$tab, 'label' => 'Tab '.$tab, 'fields' => $placements];
        }

        $definition = ['context' => ['is_staff'], 'tabs' => $tabs];
        $this->yaml = Yaml::dump($definition, 6);
        $this->files = new FileLayoutSource([]);
        $path = sys_get_temp_dir().'/phil-field-layout-bundle-bench.yaml';
        file_put_contents($path, $this->yaml);
        $this->cached = new FileLayoutSource(['bench' => $path], cache: new ArrayAdapter(deepClone: false));
        $this->cached->layout('bench');

        $this->factory = Forms::createFormFactoryBuilder()
            ->addType(new FieldLayoutType(new Layouts([]), new LayoutContext()))
            ->getFormFactory();
        $this->options = ['layout' => new ArrayLayoutReader()->read($definition), 'fields' => $fields, 'context' => ['is_staff' => false]];
        $this->submitted = $submitted;
    }

    public function benchReadAYamlLayout(): int
    {
        return \count($this->files->read('bench', $this->yaml, false)->placements());
    }

    public function benchReadACachedYamlLayout(): int
    {
        return \count($this->cached->layout('bench')?->placements() ?? []);
    }

    public function benchBuildAndView(): int
    {
        return \count($this->factory->create(FieldLayoutType::class, [], $this->options)->createView()->children);
    }

    public function benchBuildAndSubmit(): int
    {
        $form = $this->factory->create(FieldLayoutType::class, [], $this->options);
        $form->submit($this->submitted);

        return \count($form->getData());
    }
}
