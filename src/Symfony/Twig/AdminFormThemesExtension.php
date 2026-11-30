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

namespace OpenStudio\CmsBundle\Symfony\Twig;

use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

/**
 * `cms_admin_form_themes`: the form themes of the screens on a Symfony host, the Bootstrap 5 theme that
 * `symfony/twig-bridge` ships. A host that draws its own back office names its own through the `CmsAdmin` layout.
 */
final class AdminFormThemesExtension extends AbstractExtension implements GlobalsInterface
{
    /** @var list<string> */
    public const array THEMES = ['bootstrap_5_layout.html.twig'];

    public function getGlobals(): array
    {
        return ['cms_admin_form_themes' => self::THEMES];
    }
}
