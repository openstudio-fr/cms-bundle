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

namespace App\Tests\ImportExport;

use App\Tests\Admin\ScreenHost;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\SiteTransferScreenContract;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The import / export screen on a Symfony application.
 */
final class SiteTransferScreenTest extends WebTestCase
{
    use ScreenHost;
    use SiteTransferScreenContract;
    use TransfersASymfonySite {
        TransfersASymfonySite::connection insteadof ScreenHost;
    }

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->startScreenHost();
    }

    public function testTheEditorsAreNotGivenTheScreen(): void
    {
        $this->client->loginUser(new InMemoryUser('editor', 'editor', ['ROLE_CMS_EDITOR']), 'main');

        self::assertSame(403, $this->sendRequest('GET', '/admin/cms/transfer'));
    }

    protected function sendFiles(string $url, array $parameters, array $files): int
    {
        $this->client->request('POST', $url, $parameters, $files, ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        return $this->client->getResponse()->getStatusCode();
    }

    protected function signInWithRights(array $rights): void
    {
        $roles = [];

        foreach ($rights as $right => $levels) {
            foreach ($levels as $level) {
                $roles[] = CmsAttributes::role(CmsAttributes::of($right, $level));
            }
        }

        // The users of the kernel of the demonstration: the roles of the provider are what a request reads.
        [$name, $password] = [
            'ROLE_CMS_TRANSFER_VIEW,ROLE_CMS_TRANSFER_UPDATE' => ['editor-transfer', 'editor'],
            'ROLE_CMS_TRANSFER_VIEW' => ['viewer-transfer', 'viewer'],
            'ROLE_CMS_SETTINGS_VIEW' => ['viewer-settings', 'viewer'],
        ][implode(',', $roles)];

        $this->client->loginUser(new InMemoryUser($name, $password, $roles), 'main');
    }

    protected function readInFrench(): void
    {
        // The same kernel answers from now on: a new one would not have the listener.
        $this->client->disableReboot();
        // Before the translator takes the language of the request.
        $this->client->getContainer()->get('event_dispatcher')->addListener(KernelEvents::REQUEST, static function (RequestEvent $event): void {
            $event->getRequest()->setLocale('fr_FR');
        }, 50);
    }

    protected function transferDirectory(): string
    {
        return \dirname(__DIR__, 2).'/var/theliacms/transfers';
    }
}
