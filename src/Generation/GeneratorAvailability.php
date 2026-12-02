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

namespace OpenStudio\CmsBundle\Generation;

/**
 * Whether the host can serve a generation now, per usage: what a screen asks before it offers a button that would be
 * refused. The usage is the one the button's call runs under (`theliacms.page_generation`, `theliacms.page_translation`,
 * `theliacms.component`, `theliacms.text`).
 *
 * The screens read it through the Twig function `cms_ai_available()`. It hides an entry, it does not guard a route: a
 * route that calls the generator keeps its own refusal.
 */
interface GeneratorAvailability
{
    public function isAvailable(string $usage): bool;
}
