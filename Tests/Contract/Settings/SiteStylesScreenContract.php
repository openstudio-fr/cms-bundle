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

namespace OpenStudio\CmsBundle\Tests\Contract\Settings;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\SiteStylesheets;
use OpenStudio\CmsBundle\Tests\Support\FontsOfATest;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The screen of the styles of the site, requested over HTTP: what it offers, what a publication puts online, the
 * version before, the fonts, and who may do which. The theme of the host declares at least `--color-dark`,
 * `--color-focus` pointing at it, `--font-sans` and the size of a first heading.
 */
trait SiteStylesScreenContract
{
    private const string STYLES = '/admin/cms/styles';

    private const string FONT = 'wOF2 of the test';

    /** @var list<string> */
    private array $fontsBefore = [];

    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    /**
     * @param array<string, mixed>        $parameters
     * @param array<string, UploadedFile> $files
     */
    abstract protected function sendFiles(string $url, array $parameters, array $files): int;

    abstract protected function followTheRedirect(): Crawler;

    abstract protected function lastBody(): string;

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    abstract protected function serviceOfTheHost(string $class): object;

    /**
     * Signs in another administrator, who holds these rights and no other.
     *
     * @param array<string, list<AccessLevel>> $rights
     */
    abstract protected function signInWithRights(array $rights): void;

    abstract protected function beginActivityLog(): void;

    /** @return list<array{action: string, message: string, resource: string}> */
    abstract protected function activityLogged(): array;

    // After the setUp() of the host, which starts its kernel, and before its tearDown().
    #[Before(priority: -10)]
    protected function rememberTheFonts(): void
    {
        $this->fontsBefore = $this->serviceOfTheHost(SiteFonts::class)->all();
        $this->forgetTheStyles();
    }

    #[After(priority: 10)]
    protected function forgetTheStylesAndTheFontsOfTheTest(): void
    {
        $fonts = $this->serviceOfTheHost(SiteFonts::class);

        foreach (array_diff($fonts->all(), $this->fontsBefore) as $file) {
            // The directory may be the one of a site somebody works on: only the fonts of the test go.
            if (self::FONT === file_get_contents((string) $fonts->path($file))) {
                FontsOfATest::remove($fonts, $file);
            }
        }

        $this->forgetTheStyles();
    }

    public function testTheScreenOffersWhatTheThemeDeclares(): void
    {
        $screen = $this->openScreen(self::STYLES);

        $dark = $this->setting($screen, '--color-dark');
        self::assertSame(['color', '#ff4822', ''], [$dark->attr('data-kind'), $dark->attr('data-value'), $dark->attr('data-choice')]);
        self::assertSame('var(--color-dark)', $this->setting($screen, '--color-focus')->attr('data-written'), 'It follows the other one until it is chosen.');
        self::assertSame('2.375rem', $this->setting($screen, '--font-size-h1-d')->attr('data-value'));
        self::assertStringNotContainsString('Weight:', $this->setting($screen, '--font-weight-h1')->text(), 'The prefix of the catalogue is not for the screen.');
        self::assertGreaterThan(5, $this->setting($screen, '--font-sans')->filterXPath('.//option[starts-with(@value, "stack:")]')->count());
        self::assertSame(0, $this->setting($screen, '--font-sans')->filterXPath('.//option[@value="theme:--font-sans"]')->count(), 'A font is not offered in its own place.');
        self::assertSame(1, $screen->filterXPath('//iframe[@data-testid="cms-styles-frame"]')->count());
        self::assertSame(3, $screen->filterXPath('//*[@data-testid="cms-styles-widths"]//input')->count());
        self::assertSame(2, $screen->filterXPath('//*[@data-testid="cms-styles-screens"]//input')->count(), 'The headings have their sizes by screen.');
        self::assertSame(0, $screen->filterXPath('//*[@data-cms-styles-screen="desktop" and @hidden]')->count());
        self::assertSame(0, $screen->filterXPath('//form[@data-testid="cms-styles-restore-form"]')->count(), 'Nothing was published: there is no version before.');
        self::assertSame(1, $screen->filterXPath('//a[@data-testid="bo-nav-cms-styles"]')->count());
    }

    public function testAPublicationIsOnlineForTheWholeSiteAndTheVersionBeforeComesBack(): void
    {
        self::assertStringNotContainsString('site-styles.css', $this->headOfTheSite());
        $this->beginActivityLog();

        $done = $this->publish(['--color-dark' => '#112233', '--font-size-h1-d' => '4rem']);
        self::assertSame(1, $done->filterXPath('//*[@data-testid="bo-flash-success"]')->count());
        self::assertSame('#112233', $this->setting($done, '--color-dark')->attr('data-choice'));
        self::assertStringContainsString(":root {\n    --color-dark: #112233;\n    --font-size-h1-d: 4rem;\n}", $this->stylesheet());
        self::assertSame(1, preg_match('#/cms/site-styles\.css\?v=([0-9a-f]+)#', $this->headOfTheSite(), $first));

        $this->publish(['--color-dark' => '#445566']);
        self::assertSame(1, preg_match('#/cms/site-styles\.css\?v=([0-9a-f]+)#', $this->headOfTheSite(), $second));
        self::assertNotSame($first[1], $second[1], 'A new address: the browsers keep the former one for a year.');

        $screen = $this->openScreen(self::STYLES);
        $form = $screen->filterXPath('//form[@data-testid="cms-styles-restore-form"]');
        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => $this->tokenOf($form)]));
        self::assertSame('#112233', $this->setting($this->followTheRedirect(), '--color-dark')->attr('data-choice'));
        self::assertStringContainsString('--font-size-h1-d: 4rem;', $this->stylesheet());

        self::assertSame([
            ['action' => 'PUBLISH', 'message' => 'Site styles published (2 changed from the theme)', 'resource' => CmsResources::STYLES],
            ['action' => 'PUBLISH', 'message' => 'Site styles published (1 changed from the theme)', 'resource' => CmsResources::STYLES],
            ['action' => 'RESTORE', 'message' => 'Site styles: the version before is online again', 'resource' => CmsResources::STYLES],
        ], $this->activityLogged());

        $this->publish([]);
        self::assertStringNotContainsString('site-styles.css', $this->headOfTheSite(), 'Back to the theme: nothing is linked.');
    }

    public function testAPublicationIsWholeOrIsNot(): void
    {
        $this->publish(['--color-dark' => '#112233']);

        foreach ([
            ['--color-dark' => '#445566', '--color-focus' => 'red;} body { display: none'],
            ['--color-dark' => '#445566', '--color-nobody-declares' => '#000000'],
            ['--color-dark' => '#445566', '--font-sans' => 'file:Gone.woff2'],
        ] as $values) {
            self::assertSame(1, $this->publish($values)->filterXPath('//*[@data-testid="bo-flash-danger"]')->count());
            self::assertSame(['--color-dark' => '#112233'], $this->serviceOfTheHost(SiteStyles::class)->choices()->values);
        }

        $screen = $this->openScreen(self::STYLES);
        self::assertSame(302, $this->sendRequest('POST', self::STYLES.'/publish', ['_token' => $this->tokenOf($screen->filterXPath('//form[@data-testid="cms-styles-publish-form"]')), 'values' => 'not json']));
        self::assertSame(['--color-dark' => '#112233'], $this->serviceOfTheHost(SiteStyles::class)->choices()->values);
    }

    public function testAFontOfTheSiteIsSentServedUsedAndDeletedOnceNothingWritesWithIt(): void
    {
        $token = $this->tokenOfTheScreen();
        self::assertSame(201, $this->sendFiles(self::STYLES.'/fonts', ['_token' => $token], ['font' => $this->font('Ma Police.woff2', self::FONT)]));
        $font = json_decode($this->lastBody(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(1, preg_match('/^Ma-Police(-\d+)?\.woff2$/', $font['file']));
        self::assertSame('file:'.$font['file'], $font['choice']);

        self::assertSame(200, $this->sendRequest('GET', $font['url']));

        $screen = $this->publish(['--font-sans' => $font['choice']]);
        self::assertSame(1, $this->setting($screen, '--font-sans')->filterXPath(\sprintf('.//option[@value="%s"]', $font['choice']))->count());
        $sheet = $this->stylesheet();
        self::assertStringContainsString('src: url("'.$font['url'].'")', $sheet);
        self::assertStringContainsString('--font-sans: "'.basename($font['file'], '.woff2').'", system-ui, sans-serif;', $sheet);

        self::assertSame(409, $this->sendRequest('POST', self::STYLES.'/fonts/delete', ['_token' => $token, 'file' => $font['file']]));
        $this->publish([]);
        self::assertSame(409, $this->sendRequest('POST', self::STYLES.'/fonts/delete', ['_token' => $token, 'file' => $font['file']]), 'The version before writes with it, and may come back.');
        $this->publish(['--color-dark' => '#112233']);
        self::assertSame(200, $this->sendRequest('POST', self::STYLES.'/fonts/delete', ['_token' => $token, 'file' => $font['file']]));
        self::assertFalse($this->serviceOfTheHost(SiteFonts::class)->has($font['file']));
    }

    public function testAFileThatIsNotAFontIsRefused(): void
    {
        $token = $this->tokenOfTheScreen();

        self::assertSame(422, $this->sendFiles(self::STYLES.'/fonts', ['_token' => $token], ['font' => $this->font('Police.woff2', '<?php echo 1;')]));
        self::assertNotSame('', json_decode($this->lastBody(), true, 512, \JSON_THROW_ON_ERROR)['message']);
        self::assertSame(422, $this->sendFiles(self::STYLES.'/fonts', ['_token' => $token], []));
        self::assertSame($this->fontsBefore, $this->serviceOfTheHost(SiteFonts::class)->all());
    }

    public function testWhoMayOnlyLookTriesAndDoesNotPublish(): void
    {
        $this->publish(['--color-dark' => '#112233']);
        $this->signInWithRights([CmsResources::STYLES => [AccessLevel::View]]);

        $screen = $this->openScreen(self::STYLES);
        self::assertSame(0, $screen->filterXPath('//form[@data-testid="cms-styles-publish-form" or @data-testid="cms-styles-restore-form"] | //input[@type="file"]')->count());
        $token = (string) $screen->filterXPath('//meta[@name="bo-token"]')->attr('content');

        foreach (['/publish' => ['values' => '{}'], '/restore' => [], '/fonts' => [], '/fonts/delete' => ['file' => 'A.woff2']] as $path => $parameters) {
            self::assertSame(403, $this->sendRequest('POST', self::STYLES.$path, ['_token' => $token, ...$parameters]), $path);
        }

        self::assertSame(['--color-dark' => '#112233'], $this->serviceOfTheHost(SiteStyles::class)->choices()->values);
    }

    public function testTheSettingsDoNotOpenTheStyles(): void
    {
        $this->signInWithRights([CmsResources::SETTINGS => [AccessLevel::View]]);

        self::assertSame(403, $this->sendRequest('GET', self::STYLES));
    }

    /**
     * @param array<string, string> $values
     */
    private function publish(array $values): Crawler
    {
        $form = $this->openScreen(self::STYLES)->filterXPath('//form[@data-testid="cms-styles-publish-form"]');
        self::assertSame(302, $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => $this->tokenOf($form), 'values' => json_encode((object) $values, \JSON_THROW_ON_ERROR)]));

        return $this->followTheRedirect();
    }

    private function setting(Crawler $screen, string $variable): Crawler
    {
        $setting = $screen->filterXPath(\sprintf('//*[@data-cms-style="%s"]', $variable));
        self::assertSame(1, $setting->count(), $variable);

        return $setting;
    }

    private function tokenOf(Crawler $form): string
    {
        return (string) $form->filterXPath('.//input[@name="_token"]')->attr('value');
    }

    private function tokenOfTheScreen(): string
    {
        return (string) $this->openScreen(self::STYLES)->filterXPath('//meta[@name="bo-token"]')->attr('content');
    }

    private function stylesheet(): string
    {
        self::assertSame(200, $this->sendRequest('GET', '/cms/site-styles.css'));

        return $this->lastBody();
    }

    /** What the places of the theme write in the head of any page. */
    private function headOfTheSite(): string
    {
        return implode(' ', $this->serviceOfTheHost(SiteStylesheets::class)->hrefs());
    }

    private function font(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-font-');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, test: true);
    }

    private function forgetTheStyles(): void
    {
        $store = $this->serviceOfTheHost(SettingStore::class);
        $store->delete(SiteStyles::CHOICES);
        $store->delete(SiteStyles::PREVIOUS_CHOICES);
    }
}
