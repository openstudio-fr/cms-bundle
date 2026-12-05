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

namespace App\Tests\Admin;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The minimal stylesheet of the layout of the screens on a Symfony application, as the route of the bundle serves it: the
 * screens hide parts of themselves with `.d-none` (Bootstrap does it on Thelia), so the sheet has to.
 */
final class LayoutStylesheetTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testTheServedSheetHidesWhatCarriesDNone(): void
    {
        self::assertMatchesRegularExpression('/(^|\s)\.d-none\s*\{\s*display:\s*none\s*!important;\s*\}/', $this->sheet());
    }

    public function testTheBreakpointFormsTheScreensWriteBesideDNoneComeAfterItAndShowAboveTheirWidth(): void
    {
        $sheet = $this->sheet();
        $none = strpos($sheet, '.d-none {');

        self::assertNotFalse($none);
        foreach (['768px' => '.d-md-block { display: block', '992px' => '.d-lg-block { display: block', '1200px' => '.d-xl-table-cell { display: table-cell'] as $width => $rule) {
            $position = strpos($sheet, '@media (min-width: '.$width.') { '.$rule);

            self::assertNotFalse($position, $rule);
            self::assertGreaterThan($none, $position, $rule.' must come after .d-none to win above its width.');
        }
    }

    private function sheet(): string
    {
        $this->client->request('GET', '/cms/admin-assets/cms-admin.css');
        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();

        return $response instanceof BinaryFileResponse ? (string) file_get_contents($response->getFile()->getPathname()) : (string) $response->getContent();
    }
}
