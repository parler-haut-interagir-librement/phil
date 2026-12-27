<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Infrastructure\Twig;

use Phil\LivePreviewBundle\Application\CheckLevel;
use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewTargets;
use Phil\LivePreviewBundle\Infrastructure\Http\Routes;
use Stringable;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The panel of a target beside the form it is edited with.
 *
 * @phpstan-type Devices array<array-key, array{label: ?string, width: int, height: int}>
 */
final readonly class PreviewPanel
{
    public const string TEMPLATE = '@PhilLivePreview/panel.html.twig';

    private const string DOMAIN = 'phil_live_preview';

    /** The devices whose label the bundle translates. */
    private const array NAMED = ['phone', 'tablet', 'desktop'];

    /** What the controller says, by the key it asks for. */
    private const array MESSAGES = ['blocked', 'cookies', 'detached', 'failed', 'framing', 'gone', 'noProblem', 'otherHost', 'problems', 'session', 'tooLarge', 'unavailable'];

    /**
     * @param Devices $devices
     */
    public function __construct(
        private PreviewTargets $targets,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private array $devices,
        private int $debounce,
    ) {
    }

    /**
     * @param string                     $target the name of the target
     * @param int|string|Stringable|null $id     the identifier of the content, or null for a new one
     * @param string                     $form   the `id` attribute of the form
     */
    public function render(Environment $twig, string $target, int|string|Stringable|null $id, string $form): string
    {
        $parameters = ['target' => $target];

        if (null !== $id) {
            $parameters['id'] = $id;
        }

        return $twig->render(self::TEMPLATE, [
            'form' => $form,
            'frame' => $this->urls->generate(Routes::FRAME),
            'modes' => array_map(fn (PreviewMode $mode): array => [
                'label' => $mode->label instanceof TranslatableInterface ? $mode->label->trans($this->translator) : $mode->label,
                'url' => $this->urls->generate(Routes::RENDER, ['mode' => $mode->name] + $parameters),
            ], $this->targets->get($target)->modes()),
            'devices' => $this->devices(),
            'debounce' => $this->debounce,
            'messages' => $this->messages(),
        ]);
    }

    /**
     * @return list<array{label: string, width: int, height: int}>
     */
    private function devices(): array
    {
        $devices = [];

        foreach ($this->devices as $name => $device) {
            $devices[] = [
                'label' => $device['label'] ?? (\in_array($name, self::NAMED, true) ? $this->trans('device.'.$name) : (string) $name),
                'width' => $device['width'],
                'height' => $device['height'],
            ];
        }

        return $devices;
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        $messages = [];

        foreach (self::MESSAGES as $key) {
            $messages[$key] = $this->trans('message.'.$key);
        }

        foreach (CheckLevel::cases() as $level) {
            $messages[$level->value] = $this->trans('level.'.$level->value);
        }

        return $messages;
    }

    private function trans(string $key): string
    {
        return $this->translator->trans('phil_live_preview.'.$key, [], self::DOMAIN);
    }
}
