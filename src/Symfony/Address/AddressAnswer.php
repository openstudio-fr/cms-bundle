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

namespace OpenStudio\CmsBundle\Symfony\Address;

/**
 * The answer of `AddressResolution`: a page in a locale (`Page`, `Home`), or a redirect with its absolute target
 * and, when the redirect leads to a page, which one (a former address, never the cut of a trailing slash).
 */
final readonly class AddressAnswer
{
    private function __construct(
        public AddressAnswerKind $kind,
        public ?int $pageId = null,
        public ?string $locale = null,
        public ?string $location = null,
    ) {
    }

    public static function page(int $pageId, string $locale): self
    {
        return new self(AddressAnswerKind::Page, $pageId, $locale);
    }

    public static function home(int $pageId, string $locale): self
    {
        return new self(AddressAnswerKind::Home, $pageId, $locale);
    }

    public static function redirect(string $location, ?int $pageId = null, ?string $locale = null): self
    {
        return new self(AddressAnswerKind::Redirect, $pageId, $locale, $location);
    }
}
