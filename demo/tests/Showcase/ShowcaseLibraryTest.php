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

namespace App\Tests\Showcase;

use App\Tests\Admin\ScreenHost;
use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\SectionAvailability;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Showcase\CmsComponentLibrary;
use OpenStudio\CmsBundle\Symfony\Component\ShowcaseToolkitAddresses;
use OpenStudio\CmsBundle\Tests\Contract\Showcase\ShowcaseLibraryContract;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Twig\Environment;

/**
 * The library of the component showcase on a Symfony application with the showcase 0.5 installed and its routes
 * imported: the contract of the library, then the screens of the showcase itself (the list, the page of a component, the
 * frame of its example), and the links the screens of the CMS draw to them.
 */
final class ShowcaseLibraryTest extends WebTestCase
{
    use ScreenHost;
    use ShowcaseLibraryContract;

    protected function setUp(): void
    {
        $this->startScreenHost();
    }

    protected function cmsLibrary(): CmsComponentLibrary
    {
        return $this->service('test.'.CmsComponentLibrary::class);
    }

    protected function sectionCatalog(): SectionCatalog
    {
        return $this->service('test.'.SectionCatalog::class);
    }

    protected function sectionAvailability(): SectionAvailability
    {
        return $this->service('test.'.SectionAvailability::class);
    }

    protected function twig(): Environment
    {
        return $this->service('twig');
    }

    protected function fetchFrame(string $address): array
    {
        $this->client->request('GET', (string) parse_url($address, \PHP_URL_PATH));

        return ['status' => $this->client->getResponse()->getStatusCode(), 'body' => $this->lastBody()];
    }

    public function testTheListOfTheShowcaseOffersTheLibraryAndItsComponents(): void
    {
        $this->openScreen('/_showcase/');
        $body = $this->lastBody();

        self::assertStringContainsString('Pages and sections', $body);
        self::assertStringContainsString('href="/_showcase/cms/cms:richtext"', $body, 'A component of the theme keeps its colons in the address.');
    }

    public function testThePageOfAComponentShowsItsFrameItsCodeAndNoFormToTryValues(): void
    {
        $this->openScreen('/_showcase/cms/'.RichTextSection::NAME);
        $body = $this->lastBody();

        self::assertStringContainsString('src="/_showcase/cms/cms:richtext/default/preview"', $body);
        self::assertStringContainsString('cms_component_preview(&#039;cms:richtext&#039;)', $body, 'The code is the one of the example: the frame of the signed preview.');
        self::assertStringNotContainsString('showcase-preview-with-try', $body, 'The sections of the CMS are tried in the screens of the CMS: a free example has no form of the showcase.');
    }

    public function testTheBarePageOfTheExampleFramesTheSignedPreviewOfTheBundle(): void
    {
        $this->openScreen('/_showcase/cms/'.RichTextSection::NAME.'/default/preview');

        self::assertMatchesRegularExpression('#<iframe src="/cms-component-preview/section-cms:richtext/fr_FR/\d+/[a-f0-9]{64}"#', $this->lastBody(), 'Signed for the default language of the site.');
    }

    public function testAComponentPutAwayInTheCmsHasNoPageInTheShowcase(): void
    {
        $availability = $this->sectionAvailability();
        $name = 'cms:image';

        try {
            self::assertTrue($availability->canBeDisabled($name));
            self::assertSame(200, $this->sendRequest('GET', '/_showcase/cms/'.$name));

            $availability->setOffered($name, false);

            self::assertSame(404, $this->sendRequest('GET', '/_showcase/cms/'.$name));
            self::assertSame(404, $this->sendRequest('GET', '/_showcase/cms/'.$name.'/default/preview'));
        } finally {
            $availability->setOffered($name, true);
        }
    }

    public function testTheScreensOfTheCmsLinkToTheShowcase(): void
    {
        $list = $this->openScreen('/admin/cms/components')->filterXPath('//*[@data-testid="cms-components-toolkit"]');
        self::assertSame(1, $list->count(), 'The list links to the showcase, which this host serves.');
        self::assertSame('/_showcase/', $list->attr('href'));

        $component = $this->openScreen('/admin/cms/components/'.RichTextSection::NAME)->filterXPath('//*[@data-testid="cms-component-toolkit"]');
        self::assertSame(1, $component->count());
        self::assertSame('/_showcase/cms/cms:richtext', $component->attr('href'), 'The page of a component links to its own page in the showcase.');
    }

    public function testAUserTheShowcaseRefusesSeesNoLinkToIt(): void
    {
        // The access rule of the showcase is ROLE_CMS_ADMIN (the kernel), and in debug it lets everyone in: a kernel
        // without debug, and a viewer of the settings, who opens the components.
        self::ensureKernelShutdown();
        $this->client = self::createClient(['debug' => false]);
        $this->client->loginUser(new InMemoryUser('viewer-settings', 'viewer', ['ROLE_CMS_SETTINGS_VIEW']), 'main');

        self::assertSame(0, $this->openScreen('/admin/cms/components')->filterXPath('//*[@data-testid="cms-components-toolkit"]')->count());
        self::assertSame(0, $this->openScreen('/admin/cms/components/'.RichTextSection::NAME)->filterXPath('//*[@data-testid="cms-component-toolkit"]')->count());
        self::assertSame(404, $this->sendRequest('GET', '/_showcase/'), 'The link would have led to a page the showcase refuses.');
    }

    public function testTheToolkitOfThisHostIsTheShowcaseWhereItsRoutesAreImportedAndTheRequestMayOpenIt(): void
    {
        $toolkit = $this->service('test.'.ToolkitAddresses::class);
        self::assertInstanceOf(ShowcaseToolkitAddresses::class, $toolkit);

        $requests = $this->service('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);

        self::assertNull($toolkit->url(), 'No request in hand (a command): no address.');

        $requests->push(Request::create('/admin/cms/components'));

        self::assertSame('/_showcase/', $toolkit->url());
        self::assertSame('/_showcase/cms/Partial:cms-form', $toolkit->component('Partial:cms-form'));
        self::assertSame('/_showcase/cms/Layouts:Subheader:Base', $toolkit->component('Layouts:Subheader:Base'));
        self::assertNull($toolkit->component('a name with spaces'), 'A name the showcase refuses has no address.');
    }
}
