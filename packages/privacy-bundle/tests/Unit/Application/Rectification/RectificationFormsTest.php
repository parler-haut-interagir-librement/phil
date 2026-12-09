<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Application\Rectification;

use Override;
use Phil\PrivacyBundle\Application\Contract\RectificationLinks;
use Phil\PrivacyBundle\Application\Rectification\RectificationForms;
use Phil\PrivacyBundle\Domain\Rectification\RectificationLink;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RectificationForms::class)]
final class RectificationFormsTest extends TestCase
{
    public function testTheFormsAreSortedByModuleThenInTheOrderOfEachModule(): void
    {
        $forms = new RectificationForms([
            $this->module('shop', ['/shop/addresses' => 'Addresses', '/shop/billing' => 'Billing']),
            $this->module('members', ['/account/profile' => 'Profile']),
            $this->module('newsletter', []),
        ]);

        $links = $forms->of(DataSubject::fromString('member-1'));

        self::assertSame(
            [['members', 'Profile', '/account/profile'], ['shop', 'Addresses', '/shop/addresses'], ['shop', 'Billing', '/shop/billing']],
            array_map(static fn (RectificationLink $link): array => [$link->module->value, $link->label, $link->url], $links),
        );
    }

    public function testEachModuleIsAskedAboutThePerson(): void
    {
        $module = new class implements RectificationLinks {
            /**
             * @var list<string>
             */
            public array $asked = [];

            #[Override]
            public function links(DataSubject $subject): array
            {
                $this->asked[] = $subject->value;

                return [];
            }
        };

        self::assertSame([], new RectificationForms([$module])->of(DataSubject::fromString('member-1')));
        self::assertSame(['member-1'], $module->asked);
    }

    /**
     * @param array<string, string> $links by address
     */
    private function module(string $name, array $links): RectificationLinks
    {
        return new readonly class($name, $links) implements RectificationLinks {
            /**
             * @param array<string, string> $links
             */
            public function __construct(private string $name, private array $links)
            {
            }

            #[Override]
            public function links(DataSubject $subject): array
            {
                $list = [];

                foreach ($this->links as $url => $label) {
                    $list[] = new RectificationLink(ModuleName::fromString($this->name), $label, $url);
                }

                return $list;
            }
        };
    }
}
