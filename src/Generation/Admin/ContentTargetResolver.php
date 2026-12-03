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

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Finds what the content screen is about from its address: a page by its id alone, or, on a host that has a catalogue,
 * an item by its type and id; 404 when there is none. It resolves the language being edited too, in the order the
 * lookups need.
 *
 * The core reads pages (`PageTargetResolver`); the Thelia adapter adds the items of the shop.
 */
interface ContentTargetResolver
{
    /**
     * @param string|null $type the type of the catalogue item; null for a page
     *
     * @throws NotFoundHttpException when the page or the item does not exist, or the host has no item of that type
     */
    public function resolve(Request $request, int $id, ?string $type = null): ContentScreenTarget;
}
