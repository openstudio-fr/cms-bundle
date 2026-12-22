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

namespace OpenStudio\CmsBundle\Tests\Support;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A translator that takes its language from the session of the request, as the one of Thelia does: every sentence comes
 * out with the language before it.
 */
final readonly class SessionReadingTranslator implements TranslatorInterface
{
    public function __construct(private Request $request)
    {
    }

    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        return '['.($locale ?? $this->getLocale()).'] '.strtr($id, $parameters);
    }

    public function getLocale(): string
    {
        return (string) $this->request->getSession()->get('language');
    }
}
