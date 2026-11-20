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

namespace OpenStudio\CmsBundle\Symfony\Security;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;

/**
 * The names a Symfony application checks the rights of the product by:
 * `cms.<right>.<level>` (`cms.page.update`, `cms.form.answers.export.view`),
 * and a role per attribute (`ROLE_CMS_PAGE_UPDATE`) to grant one right at one
 * level.
 */
final class CmsAttributes
{
    private const string RIGHT_PREFIX = 'admin.cms.';

    public static function of(string $right, AccessLevel $level): string
    {
        if (!str_starts_with($right, self::RIGHT_PREFIX)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a right of the product.', $right));
        }

        return 'cms.'.substr($right, \strlen(self::RIGHT_PREFIX)).'.'.$level->value;
    }

    /** The role that grants this attribute alone. */
    public static function role(string $attribute): string
    {
        return 'ROLE_'.strtoupper(strtr($attribute, ['.' => '_', '-' => '_']));
    }

    /**
     * Every attribute, with the right it is checked on.
     *
     * @return array<string, string>
     */
    public static function rights(): array
    {
        $rights = [];

        foreach (CmsResources::all() as $right) {
            foreach (AccessLevel::cases() as $level) {
                $rights[self::of($right, $level)] = $right;
            }
        }

        return $rights;
    }
}
