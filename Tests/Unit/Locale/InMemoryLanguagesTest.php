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

namespace OpenStudio\CmsBundle\Tests\Unit\Locale;

use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Tests\Contract\Locale\LanguagesContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * The double the unit tests read languages from keeps the contract of the
 * adapters.
 */
final class InMemoryLanguagesTest extends TestCase
{
    use LanguagesContract;

    private ?InMemoryLanguages $languages = null;

    protected function languagesWith(array $languages): Languages
    {
        return $this->languages = new InMemoryLanguages($languages);
    }

    protected function visitIn(?string $locale): void
    {
        self::assertInstanceOf(InMemoryLanguages::class, $this->languages);
        $this->languages->visitor = $locale;
    }

    protected function newSession(): SessionInterface
    {
        return new Session(new MockArraySessionStorage());
    }

    protected function askingToEdit(?string $locale, SessionInterface $session): Request
    {
        $request = Request::create('/admin/cms', 'GET', null === $locale ? [] : [EditedLocale::PARAMETER => $locale]);
        $request->setSession($session);

        return $request;
    }
}
