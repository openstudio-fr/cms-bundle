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

namespace OpenStudio\CmsBundle\Front;

use OpenStudio\CmsBundle\Http\PageCacheListener;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Page\ServedPage;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Theme\Place\PlaceOrder;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Draws, for an administrator who may change pages, a button that opens the
 * content screen of what the site shows: the CMS page served (the home page
 * and the page shown on a missing address included), or the document of the
 * catalogue item the page is about, where the host has a catalogue.
 *
 * At the bottom of the body, so the documents of the page are printed by the
 * time it asks which one is there. The administrator is read from the
 * session of the host; behind a proxy that drops that cookie, nobody is
 * recognised and no button is drawn.
 *
 * Neither preview of the back office shows it: the preview of a page never
 * marks the page served, and the preview of an item prints a draft, which is
 * never recorded.
 */
#[AsTaggedItem(priority: PlaceOrder::EDIT_BUTTON)]
final readonly class EditButtonPlaceWriter implements PlaceWriter
{
    public const string HOOK = 'layout.body.bottom';

    private const string TEMPLATE = '@OpenStudioCms/front/edit-button.html.twig';

    public function __construct(
        private RequestStack $requests,
        private AdministratorAccess $access,
        private EditButtonLinks $links,
        private Languages $languages,
        private TranslatorInterface $translator,
        private Environment $twig,
    ) {
    }

    public function writes(string $place): bool
    {
        return self::HOOK === $place;
    }

    public function write(string $place, array $parameters): string
    {
        $request = $this->requests->getMainRequest();

        if (self::HOOK !== $place || null === $request) {
            return '';
        }

        // What the page shows first: it is read from the request, while the
        // administrator is reloaded from the database once per request.
        $target = $this->target($request);

        if (null === $target || !$this->maySeeTheButton()) {
            return '';
        }

        // The page now carries a link to the back office for this one person.
        $request->attributes->set(PageCacheListener::PERSONAL_ATTRIBUTE, true);

        return $this->twig->render(self::TEMPLATE, [
            'url' => $target['url'],
            'label' => $target['label'],
        ]);
    }

    private function maySeeTheButton(): bool
    {
        // The guard of the module lets a reader open the screen; the button
        // says "edit", so it is drawn for whoever may change the pages. Only an
        // administrator holds the role: a visitor, or a customer, is refused
        // here.
        return $this->access->isGranted(CmsResources::PAGE, AccessLevel::Update);
    }

    /**
     * @return array{url: string, label: string}|null
     */
    private function target(Request $request): ?array
    {
        // The translation being read is the one the screen opens on.
        $locale = $this->languages->visitor()->locale;
        $pageId = $request->attributes->getInt(ServedPage::PAGE);

        if ($pageId > 0) {
            return [
                'url' => $this->links->ofPage($pageId, $locale),
                'label' => $this->translator->trans('Edit this page', [], TranslationDomain::NAME),
            ];
        }

        $url = $this->links->ofCatalogueItem($request, $locale);

        if (null === $url) {
            return null;
        }

        return [
            'url' => $url,
            'label' => $this->translator->trans('Edit the content of this page', [], TranslationDomain::NAME),
        ];
    }
}
