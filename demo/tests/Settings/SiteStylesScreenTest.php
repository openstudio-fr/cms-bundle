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

namespace App\Tests\Settings;

use App\Tests\Admin\ScreenHost;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use OpenStudio\CmsBundle\Tests\Contract\Settings\SiteStylesScreenContract;
use PHPUnit\Framework\Attributes\Before;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The screen of the styles of the site on a Symfony application, whose theme declares its variables in the file the
 * themes of Thelia use.
 */
final class SiteStylesScreenTest extends WebTestCase
{
    use ScreenHost;
    use SiteStylesScreenContract;

    #[Before(priority: 10)]
    protected function startTheHost(): void
    {
        self::ensureKernelShutdown();
        $this->startScreenHost();
    }

    public function testTheEditorsAreNotGivenTheScreen(): void
    {
        $this->client->loginUser(new InMemoryUser('editor', 'editor', ['ROLE_CMS_EDITOR']), 'main');

        self::assertSame(403, $this->sendRequest('GET', '/admin/cms/styles'));
    }

    public function testAColourTheProductDoesNotKnowIsOfferedUnderItsOwnName(): void
    {
        $setting = $this->openScreen('/admin/cms/styles')->filterXPath('//*[@data-cms-style="--color-night-blue"]');

        self::assertSame('Night blue', trim($setting->filterXPath('.//label')->text()));
    }

    public function testTheSizesOfTheButtonsAreOfferedFromTheLargestToTheSmallest(): void
    {
        $buttons = $this->openScreen('/admin/cms/styles')->filterXPath('//*[@data-testid="cms-styles-buttons"]//*[@data-cms-style]');

        self::assertSame(
            [['--font-size-button-l', 'size', '1rem'], ['--font-size-button-m', 'size', '0.875rem'], ['--font-size-button-s', 'size', '0.75rem']],
            $buttons->extract(['data-cms-style', 'data-kind', 'data-value']),
        );
    }

    protected function serviceOfTheHost(string $class): object
    {
        $service = $this->service('test.'.$class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    protected function sendFiles(string $url, array $parameters, array $files): int
    {
        $this->client->request('POST', $url, $parameters, $files, ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        return $this->client->getResponse()->getStatusCode();
    }

    protected function signInWithRights(array $rights): void
    {
        $right = (string) array_key_first($rights);
        // The users of the kernel of the demonstration: the roles of the provider are what a request reads.
        $name = ['admin.cms.styles' => 'viewer-styles', 'admin.cms.settings' => 'viewer-settings'][$right];

        $this->client->loginUser(new InMemoryUser($name, 'viewer', [CmsAttributes::role(CmsAttributes::of($right, $rights[$right][0]))]), 'main');
    }
}
