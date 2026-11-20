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

namespace App\Controller;

use OpenStudio\CmsBundle\Symfony\Address\PageAddressListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stands for the page a visitor reaches on its address until the core renders
 * one (step 5): it says which page and which language the address led to.
 */
final readonly class PageController
{
    public function __invoke(Request $request): Response
    {
        return new Response(\sprintf(
            'page %d in %s',
            (int) $request->attributes->get(PageAddressListener::PAGE),
            (string) $request->attributes->get(PageAddressListener::LOCALE),
        ), headers: ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
