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

namespace OpenStudio\CmsBundle\Generation\Admin;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\CallCosts;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What a screen says of the cost of a generation: the amount where the host knows what its calls cost (Thelia: the usage
 * log of its AI layer), and nothing where it does not (a Symfony application: its usage log keeps tokens, no price),
 * never a cost of zero.
 */
final readonly class CostWording
{
    public function __construct(
        private CallCosts $costs,
        private TranslatorInterface $translator,
    ) {
    }

    /** The amount in USD to three decimals, null when the host does not know the cost of its calls. */
    public function amount(float|string $costUsd): ?string
    {
        return $this->costs->known() ? number_format((float) $costUsd, 3, '.', '') : null;
    }

    /** The turns, the duration (written by the screen, as it always did) and, when it is known, the cost of a generation, in one line. */
    public function figures(int $turns, string $seconds, float|string $costUsd): string
    {
        $amount = $this->amount($costUsd);

        if (null === $amount) {
            return $this->translator->trans('%turns% turn(s), %duration% s', ['%turns%' => $turns, '%duration%' => $seconds], TranslationDomain::NAME);
        }

        return $this->translator->trans('%turns% turn(s), %duration% s, %cost% USD', ['%turns%' => $turns, '%duration%' => $seconds, '%cost%' => $amount], TranslationDomain::NAME);
    }
}
