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

namespace OpenStudio\CmsBundle\Documentation;

/**
 * The part of the documentation explaining each screen of the CMS, by the start of its route name; the longest start
 * that matches wins. The ids are shared by every language of the documentation: a `<section id>` or an `<h3 id>`, both
 * reached by the same fragment. A screen added later gets its link from this table, or the link to the top of the
 * documentation.
 */
final class DocumentationSections
{
    private const array SECTIONS = [
        'admin.cms.pages.content.' => 'content',
        'admin.cms.pages.' => 'pages',
        'admin.cms.pages.trash' => 'trash',
        'admin.cms.catalogue.' => 'catalogue',
        'admin.cms.tags.' => 'tags',
        'admin.cms.settings.page_types.' => 'page-templates',
        'admin.cms.settings.' => 'settings',
        'admin.cms.styles.' => 'styles',
        'admin.cms.transfer.' => 'transfer',
        'admin.cms.components.' => 'components',
        'admin.cms.skills.' => 'skills',
        'admin.cms.menus.' => 'menus',
        'admin.cms.forms.' => 'forms',
        'admin.cms.media.' => 'media',
        'admin.cms.media.svg.' => 'prepare-svg',
    ];

    public static function sectionOf(string $route): ?string
    {
        $found = null;
        $length = 0;

        foreach (self::SECTIONS as $start => $section) {
            if (str_starts_with($route, $start) && \strlen($start) > $length) {
                $found = $section;
                $length = \strlen($start);
            }
        }

        return $found;
    }
}
