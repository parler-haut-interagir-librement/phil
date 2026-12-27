<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Infrastructure\Http;

use Phil\Spaces\ModuleDefinition;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The words of the modules, from the application's catalogs. A setting, a choice or a permission has no label in its
 * definition: its translation key is made of the names, and without a translation the name itself is shown.
 */
final readonly class ModuleLabels
{
    public function __construct(
        private TranslatorInterface $translator,
        private string $domain,
    ) {
    }

    /**
     * The label of a module or of a role, which may be a translation key.
     */
    public function text(string $label): string
    {
        return $this->translator->trans($label, [], $this->domain);
    }

    /** `spaces.forum.setting.posts_per_page` */
    public function setting(ModuleDefinition $module, string $setting): string
    {
        return $this->named(\sprintf('spaces.%s.setting.%s', $module->name, $setting), $setting);
    }

    /** `spaces.forum.choice.sort.newest_first` */
    public function choice(ModuleDefinition $module, string $setting, string $choice): string
    {
        return $this->named(\sprintf('spaces.%s.choice.%s.%s', $module->name, $setting, $choice), $choice);
    }

    /**
     * @param string $permission its full name, `forum.post`, whose key is `spaces.forum.permission.post`
     */
    public function permission(ModuleDefinition $module, string $permission): string
    {
        $action = substr($permission, \strlen($module->name) + 1);

        return $this->named(\sprintf('spaces.%s.permission.%s', $module->name, $action), $action);
    }

    private function named(string $key, string $name): string
    {
        $text = $this->text($key);

        return $text === $key ? ucfirst(str_replace('_', ' ', $name)) : $text;
    }
}
