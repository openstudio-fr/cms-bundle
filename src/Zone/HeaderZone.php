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

namespace OpenStudio\CmsBundle\Zone;

use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Page\PageAuthorship;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\Transactions;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The header zone: one hidden page of the CMS (`cms_page.model = 2`, kind
 * `header`) whose published document is drawn in the header of every page of
 * the theme. It is the first content kind (`HeaderZoneKind`, ADR 20).
 *
 * It is written on the content screen of a page, which gives it drafts,
 * versions and one publication per language for free. Being no page of the
 * site, it has no address, and every read of pages that serves visitors
 * leaves it out on the `model` column (`PublishedPageRepository::isLive()`,
 * `model = 0` in the lists): only `HeaderZoneReader` names it.
 */
final readonly class HeaderZone
{
    /** The value of `cms_page.model` of a hidden page, the zone's and every content of a kind: 0 is a page, 1 the model of a type. */
    public const int MODEL = ContentKinds::MODEL;

    /** The kind of the zone, in `cms_page.content_kind`. */
    public const string KIND = 'header';

    public function __construct(
        private Languages $languages,
        private TranslatorInterface $translator,
        private PageAuthorship $authorship,
        private PageRows $pages,
        private PageContentRows $contents,
        private Transactions $transactions,
    ) {
    }

    /**
     * The zone: the first hidden page of the kind out of the bin, by id. One zone is the rule of this code alone
     * (`ensure()` makes one when `find()` finds none): no key of the table holds it.
     */
    public function find(): ?StoredPage
    {
        return $this->pages->ofKind(self::KIND)[0] ?? null;
    }

    /**
     * The zone, made when there is none. Written by hand rather than through
     * `CmsPageWriter::saveDraft()`, which gives a page its address.
     */
    public function ensure(): StoredPage
    {
        $zone = $this->find();

        if ($zone instanceof StoredPage) {
            return $zone;
        }

        $author = $this->authorship->author();

        $id = $this->transactions->run(function () use ($author): int {
            $id = $this->pages->create(new NewPage(visible: 0, model: self::MODEL, contentKind: self::KIND, createdBy: $author));

            // Named in every active language, in its own words, so the content screen of each one has a title.
            foreach ($this->languages->active() as $language) {
                $this->pages->writeTexts($id, new StoredPageTexts($language->locale, title: $this->translator->trans('Header zone', [], TranslationDomain::NAME, $language->locale)), $author);
            }

            return $id;
        });

        return $this->pages->find($id) ?? throw new \LogicException(\sprintf('The header zone #%d was written and is gone.', $id));
    }

    /**
     * @return list<string> the languages the zone is published in
     */
    public function publishedLocales(int $zoneId): array
    {
        return $this->contents->publishedLocales($zoneId);
    }
}
