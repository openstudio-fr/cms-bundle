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

use OpenStudio\CmsBundle\Symfony\Settings\ListParameter;
use OpenStudio\CmsBundle\Symfony\SymfonyServices;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

/**
 * `cms_admin_form_themes`: the form themes of the screens on a Symfony host. The parameter `openstudio_cms.admin_form_themes`
 * lists them (template names); without it, the Bootstrap 5 theme that `symfony/twig-bridge` ships. A host that draws its own
 * back office names its own. A value that is not a non-empty list of non-empty strings is refused at the first render.
 */
final class AdminFormThemesExtension extends AbstractExtension implements GlobalsInterface
{
    /** @var list<string> */
    public const array THEMES = ['bootstrap_5_layout.html.twig'];

    public function __construct(private readonly ParameterBagInterface $parameters)
    {
    }

    public function getGlobals(): array
    {
        return ['cms_admin_form_themes' => $this->themes()];
    }

    /**
     * @return list<string>
     */
    private function themes(): array
    {
        if (!$this->parameters->has(SymfonyServices::ADMIN_FORM_THEMES)) {
            return self::THEMES;
        }

        $configured = ListParameter::read($this->parameters, SymfonyServices::ADMIN_FORM_THEMES);

        if (!\is_array($configured) || !array_is_list($configured) || [] === $configured) {
            throw new \InvalidArgumentException(\sprintf('The parameter "%s" must be a non-empty list of template names.', SymfonyServices::ADMIN_FORM_THEMES));
        }

        foreach ($configured as $theme) {
            if (!\is_string($theme) || '' === trim($theme)) {
                throw new \InvalidArgumentException(\sprintf('The parameter "%s" must hold only non-empty template names.', SymfonyServices::ADMIN_FORM_THEMES));
            }
        }

        return $configured;
    }
}
