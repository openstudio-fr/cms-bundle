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

namespace App\Tests\Locale;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The catalogues `translations/openstudio_cms.<locale>.php` of the bundle are read by Symfony from the bundle: the
 * application ships no catalogue of its own.
 */
final class BundleCatalogueTest extends WebTestCase
{
    public function testTheApplicationShipsNoCatalogueOfItsOwn(): void
    {
        self::assertDirectoryDoesNotExist(\dirname(__DIR__, 2).'/translations');
    }

    public function testEveryLocaleOfTheBundleIsReadFromTheBundle(): void
    {
        self::bootKernel();
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        foreach (['en_US', 'fr_FR', 'de_DE'] as $locale) {
            $catalogue = $this->catalogue($locale);

            foreach (\array_slice($catalogue, 0, 25, true) as $key => $text) {
                self::assertSame($text, $translator->trans((string) $key, [], TranslationDomain::NAME, $locale), $locale.': '.$key);
            }
        }

        self::assertNotSame('Add a tag', $this->catalogue('fr_FR')['Add a tag']);
        self::assertSame($this->catalogue('fr_FR')['Add a tag'], $translator->trans('Add a tag', [], TranslationDomain::NAME, 'fr_FR'));
    }

    public function testAScreenOfTheBackOfficeReadsInFrench(): void
    {
        $client = self::createClient();
        $client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']), 'main');
        $dispatcher = $client->getContainer()->get('event_dispatcher');
        self::assertNotNull($dispatcher);
        // Before the locale listener of the framework (priority 16): the request is French.
        $dispatcher->addListener(KernelEvents::REQUEST, static function (RequestEvent $event): void {
            $event->getRequest()->setLocale('fr_FR');
        }, 100);

        $screen = $client->request('GET', '/admin/cms/tags');

        self::assertResponseIsSuccessful();
        $french = $this->catalogue('fr_FR');
        $text = $screen->filterXPath('//body')->text();
        self::assertStringContainsString($french['Add a tag'], $text);
        self::assertStringNotContainsString('Add a tag', $text, 'The label is the French one, not the key.');
    }

    /**
     * @return array<string, string>
     */
    private function catalogue(string $locale): array
    {
        $catalogue = require \dirname(__DIR__, 3).'/translations/openstudio_cms.'.$locale.'.php';
        self::assertIsArray($catalogue);

        return $catalogue;
    }
}
