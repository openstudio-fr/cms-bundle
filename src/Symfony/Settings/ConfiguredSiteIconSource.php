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

namespace OpenStudio\CmsBundle\Symfony\Settings;

use OpenStudio\CmsBundle\Settings\SiteIconSource;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * The icon of the site on a Symfony application: the file its parameter `openstudio_cms.site_icon_file`
 * names (an absolute path). No parameter, no icon.
 */
final readonly class ConfiguredSiteIconSource implements SiteIconSource
{
    private ?string $file;

    public function __construct(ParameterBagInterface $parameters)
    {
        $configured = $parameters->has(SymfonyServices::SITE_ICON_FILE) ? $parameters->get(SymfonyServices::SITE_ICON_FILE) : null;
        $this->file = \is_string($configured) && '' !== $configured ? $configured : null;
    }

    public function fileName(): ?string
    {
        return null === $this->file ? null : basename($this->file);
    }

    public function directory(): string
    {
        return null === $this->file ? '' : \dirname($this->file);
    }
}
