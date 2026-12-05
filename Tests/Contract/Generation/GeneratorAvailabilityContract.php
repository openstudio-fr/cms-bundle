<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenStudio\CmsBundle\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Generation\GeneratorAvailability;

/**
 * The contract of the availability of the generator, written once and run with each host: the port answers what the
 * host serves, usage by usage (the host says which in expected()), an usage nobody declared is never available, and the
 * Twig function `cms_ai_available()` renders the answer of the port, not another.
 */
trait GeneratorAvailabilityContract
{
    /** The port as the host wires it. */
    abstract protected function availability(): GeneratorAvailability;

    /** What a template draws for the usage: `yes` or `no`, from `cms_ai_available()`. */
    abstract protected function drawn(string $usage): string;

    /**
     * What the host serves now, by usage id: the four usages the module asks about.
     *
     * @return array<string, bool>
     */
    abstract protected function expected(): array;

    public function testThePortAnswersWhatTheHostServesUsageByUsage(): void
    {
        $expected = $this->expected();

        self::assertSame(['theliacms.page_generation', 'theliacms.page_translation', 'theliacms.component', 'theliacms.text'], array_keys($expected), 'The usages the screens ask about.');

        foreach ($expected as $usage => $available) {
            self::assertSame($available, $this->availability()->isAvailable($usage), $usage);
        }
    }

    public function testAnUsageNobodyDeclaredIsNotAvailable(): void
    {
        self::assertFalse($this->availability()->isAvailable('theliacms.nothing'));
        self::assertFalse($this->availability()->isAvailable(''));
        self::assertSame('no', $this->drawn('theliacms.nothing'));
    }

    public function testTheTwigFunctionDrawsTheAnswerOfThePort(): void
    {
        foreach ($this->expected() as $usage => $available) {
            self::assertSame($available ? 'yes' : 'no', $this->drawn($usage), $usage);
        }
    }
}
