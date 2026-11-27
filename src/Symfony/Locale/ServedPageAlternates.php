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

namespace OpenStudio\CmsBundle\Symfony\Locale;

use OpenStudio\CmsBundle\Locale\LanguageAlternates;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Head\PageAlternates;
use OpenStudio\CmsBundle\Page\ServedPage;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The language switcher of a Symfony host: the page being served, in every active language it can be read in, at
 * the address the core gives it there (`PageAlternates`, the one rule of hreflang too).
 *
 * A request that is not a page (a route of the application) has no page to translate: each language is offered
 * its home page, at the address the home rule gives it, and a language with no reachable home is left out.
 */
final readonly class ServedPageAlternates implements LanguageAlternates
{
    public function __construct(
        private RequestStack $requestStack,
        private Languages $languages,
        private PageAlternates $addresses,
        private CmsSettings $settings,
    ) {
    }

    public function all(): array
    {
        $request = $this->requestStack->getMainRequest();

        if (null === $request) {
            return [];
        }

        $served = $request->attributes->get(ServedPage::PAGE);
        $pageId = \is_int($served) ? $served : $this->settings->homePageId();

        if (null === $pageId) {
            return [];
        }

        $current = $this->languages->visitor()->locale;
        $alternates = [];

        foreach ($this->languages->active() as $language) {
            $url = $this->addresses->url($pageId, $language->locale);

            if (null === $url) {
                continue;
            }

            $alternates[] = [
                'locale' => $language->locale,
                'code' => $language->code,
                'title' => $language->title,
                'url' => $url,
                'current' => $language->locale === $current,
            ];
        }

        return $alternates;
    }
}
