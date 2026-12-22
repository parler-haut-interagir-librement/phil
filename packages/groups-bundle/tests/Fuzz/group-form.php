<?php

declare(strict_types=1);

/*
 * The form of a group, on text nobody wrote, split into its five fields at each line feed: whatever was typed, the
 * form never throws, and a form it accepts makes a group the domain accepts too.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Infrastructure\Http\GroupForm;
use Symfony\Component\HttpFoundation\Request;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $fields = explode("\n", $input, 5) + ['', '', '', '', ''];
    $form = GroupForm::submitted(Request::create('/', 'POST', array_combine(['slug', 'name', 'visibility', 'join_policy', 'description'], $fields)));

    if (!$form->isValid()) {
        return;
    }

    new Group('01JKG00000000000000000000A', $form->slug, $form->name, $form->description, $form->visibility(), $form->joinPolicy(), 'fuzz', new DateTimeImmutable());

    if ($form->description !== $fields[4]) {
        throw new LogicException('An accepted form keeps the description as typed.');
    }
});
$config->setMaxLen(512);
