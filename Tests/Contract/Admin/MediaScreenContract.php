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

namespace OpenStudio\CmsBundle\Tests\Contract\Admin;

use OpenStudio\CmsBundle\Page\Admin\PageDocumentSize;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;
use OpenStudio\CmsBundle\Tests\Support\Mp4Videos;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The media screens, requested over HTTP through the whole kernel by an administrator: the list (filters, search, order,
 * pages), adding images, a file that is no media, an SVG through its preparation, describing the images of a list one by
 * one, the sheet of an image (a text per language), the icon name, the bulk actions, the deletion (refused while a page
 * uses the image), the picker of the editors, the pages that use an image, the unknown images, the right to see that is
 * not the right to change, the token. Every image is stored by sending it, as an editor does, so both hosts play the same
 * cases. What a host adds around the screens (catalogue items, a video converted after the response, the navigation, the
 * sign-in) stays in the test of its host.
 */
trait MediaScreenContract
{
    private const string LIST = '/admin/cms/media';

    /** A drawing that needs no cleaning. */
    private const string CLEAN_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>';

    /** GET a screen as the administrator signed in, expecting a 200, and read it. */
    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, mixed>  $files      by field name, `files` holding the list of an upload
     * @param array<string, string> $server
     */
    abstract protected function sendFiles(string $url, array $parameters, array $files, array $server = []): int;

    abstract protected function lastScreen(): Crawler;

    abstract protected function followTheRedirect(): Crawler;

    abstract protected function lastLocation(): string;

    abstract protected function lastBody(): string;

    abstract protected function lastStatus(): int;

    abstract protected function lastContentType(): string;

    /** The access of the administrator signed in is cut down to the view of the media. */
    abstract protected function signInAsViewerOfTheMedia(): void;

    /**
     * The state of the conversion of a video, `processing` or `ready`, whatever the host made of the file.
     *
     * @param 'processing'|'ready' $status
     */
    abstract protected function setConversion(int $videoId, string $status): void;

    /** A page of the site that shows the image, written with the image in a section. */
    abstract protected function givenAPageUsing(int $imageId, string $title): int;

    /**
     * The language the screens open in, then another one the site offers.
     *
     * @return array{0: string, 1: string}
     */
    abstract protected function twoLocales(): array;

    public function testImagesAreAddedBySendingThemAndListedNewestFirst(): void
    {
        $first = $this->add(MediaFiles::raster('jpeg', name: 'armchair.jpg'));
        $second = $this->add(MediaFiles::raster('png', name: 'table.png'));

        self::assertNotSame($first, $second);
        $list = $this->openScreen(self::LIST);

        self::assertSame([$second, $first], $this->cardIds($list), 'Newest first.');
        self::assertGreaterThan(0, $list->filterXPath('//*[@data-testid="cms-media-count"]')->count(), 'The list says how many images it holds.');
        self::assertSame($second, $this->cardIds($this->openScreen(self::LIST.'?order=newest'))[0]);
        self::assertSame($first, $this->cardIds($this->openScreen(self::LIST.'?order=oldest'))[0], 'The order asked for is read.');
    }

    public function testTheListIsEmptyAtFirstAndOffersTheUploadForm(): void
    {
        $list = $this->openScreen(self::LIST);

        self::assertSame([], $this->cardIds($list));
        self::assertSame(1, $list->filterXPath('//*[@data-testid="cms-media-upload-form"]')->count());
        self::assertStringContainsString('/admin/cms/media', (string) $list->filterXPath('//*[@data-testid="cms-media-upload-form"]')->attr('action'));
    }

    public function testTheListIsSearchedFilteredByKindAndPaged(): void
    {
        $chair = $this->add(MediaFiles::raster('jpeg', name: 'chair-search.jpg'));
        $this->add(MediaFiles::raster('png', name: 'lamp-search.png'));

        self::assertSame([$chair], $this->cardIds($this->openScreen(self::LIST.'?search=chair-search')), 'The search reads the title, which an upload names after its file.');
        self::assertSame([], $this->cardIds($this->openScreen(self::LIST.'?search=nothing-called-so')));
        self::assertSame([], $this->cardIds($this->openScreen(self::LIST.'?kind=video')), 'No video among the images.');
        self::assertCount(2, $this->cardIds($this->openScreen(self::LIST.'?kind=image')));
        self::assertCount(2, $this->cardIds($this->openScreen(self::LIST.'?page=9')), 'A page too far shows the last one.');
        self::assertSame(1, $this->openScreen(self::LIST.'?view=list')->filterXPath('//*[@data-testid="cms-media-table"]')->count(), 'The list view is a table.');
        self::assertCount(2, $this->rowIds($this->lastScreen()));
    }

    public function testWhatSaysNothingInTheLanguageEditedIsToDescribe(): void
    {
        [$first, $second] = $this->twoLocales();
        $image = $this->add(MediaFiles::raster('jpeg', name: 'to-describe.jpg'));
        $this->describeFromTheSheet($image, $first, ['cms_media[alt]' => 'A green armchair']);

        self::assertSame([], $this->cardIds($this->openScreen(self::LIST.'?filter=to-describe&edit_locale='.$first)), 'Described in the language edited.');
        self::assertSame([$image], $this->cardIds($this->openScreen(self::LIST.'?filter=to-describe&edit_locale='.$second)), 'Not in the other one.');
    }

    public function testAFileThatIsNoMediaIsRefusedAndNothingIsStored(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-contract-');
        file_put_contents($path, 'not an image');

        $answer = $this->upload([new UploadedFile($path, 'notes.png', 'image/png', null, true)]);

        self::assertSame([], $answer['stored']);
        self::assertSame('notes.png', $answer['refused'][0]['name']);
        self::assertNotSame('', $answer['refused'][0]['reason']);
        self::assertSame([], $this->cardIds($this->openScreen(self::LIST)));
    }

    public function testAnUploadWithNoFileIsRefusedInJsonAndSaidOnTheListOtherwise(): void
    {
        $token = $this->tokenOf(self::LIST);
        self::assertSame(422, $this->sendRequest('POST', self::LIST, ['_token' => $token], ['HTTP_ACCEPT' => 'application/json', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));

        self::assertSame(302, $this->sendRequest('POST', self::LIST, ['_token' => $token]));
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->count(), 'The refusal is said.');
    }

    public function testASingleImageOpensItsSheetAndSeveralOpenTheQueueToDescribeInTheLanguageBeingEdited(): void
    {
        [$first, $other] = $this->twoLocales();
        $this->sendFiles(self::LIST.'?edit_locale='.$other, ['_token' => $this->tokenOf(self::LIST)], ['files' => [MediaFiles::raster('png', name: 'alone.png')]]);
        self::assertSame(302, $this->lastStatus());
        self::assertMatchesRegularExpression('#^/admin/cms/media/(\d+)\?edit_locale='.$other.'$#', $this->lastLocation(), 'A single image goes to its sheet, in the language being edited.');
        preg_match('#/media/(\d+)#', $this->lastLocation(), $found);
        self::assertSame('alone.png', $this->titleOnTheSheet((int) $found[1], $other), 'It is stored in the language being edited: named after its file there.');
        self::assertSame('', $this->titleOnTheSheet((int) $found[1], $first), 'And says nothing in the other one.');

        $this->sendFiles(self::LIST.'?edit_locale='.$other, ['_token' => $this->tokenOf(self::LIST)], ['files' => [MediaFiles::raster('png', name: 'one.png'), MediaFiles::raster('jpeg', name: 'two.jpg')]]);
        self::assertSame(302, $this->lastStatus());
        self::assertStringStartsWith('/admin/cms/media/describe?', $this->lastLocation(), 'Several go to the queue.');
        self::assertStringContainsString('edit_locale='.$other, $this->lastLocation());
        self::assertStringNotContainsString('edit_locale='.$first, $this->lastLocation());
    }

    public function testTheImagesOfAListAreDescribedOneAfterTheOther(): void
    {
        [$locale] = $this->twoLocales();
        $one = $this->add(MediaFiles::raster('png', name: 'queue-one.png'));
        $two = $this->add(MediaFiles::raster('png', name: 'queue-two.png'));

        $screen = $this->openScreen(self::LIST.'/describe?edit_locale='.$locale.'&order=oldest');
        self::assertStringContainsString('1', $screen->filterXPath('//*[@data-testid="cms-media-describe-position"]')->text(''));
        $form = $screen->filterXPath('//*[@data-testid="cms-media-describe-save"]')->form();
        $form['media_description[alt]'] = 'The first one';
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $form->getPhpValues()));
        self::assertStringContainsString('/admin/cms/media/describe', $this->lastLocation(), 'On to the next one.');
        self::assertStringContainsString('edit_locale='.$locale, $this->lastLocation());
        $nextAddress = $this->lastLocation();

        self::assertSame('The first one', $this->altOnTheSheet($one, $locale));
        $next = $this->openScreen($nextAddress);
        self::assertSame(1, $next->filterXPath('//*[@data-testid="cms-media-describe-save"]')->count(), 'The second image is the one left to describe.');

        $this->openScreen(self::LIST.'/describe?edit_locale='.$locale.'&order=oldest');
        $decorate = $this->lastScreen()->filterXPath('//*[@data-testid="cms-media-describe-save"]')->form();
        $values = $decorate->getPhpValues();
        $values['media_description']['decorative'] = '1';
        self::assertSame(302, $this->sendRequest('POST', $decorate->getUri(), $values));
        self::assertNotContains($two, $this->cardIds($this->openScreen(self::LIST.'?filter=to-describe&edit_locale='.$locale)), 'Decorative: nothing left to say.');

        self::assertSame(302, $this->sendRequest('GET', self::LIST.'/describe?edit_locale='.$locale));
        self::assertStringStartsWith(self::LIST.'?', $this->lastLocation(), 'Nothing left: back to the list.');
    }

    public function testTheSheetKeepsOneTextPerLanguage(): void
    {
        [$first, $second] = $this->twoLocales();
        $image = $this->add(MediaFiles::raster('jpeg', name: 'sheet.jpg'));

        $this->describeFromTheSheet($image, $first, ['cms_media[title]' => 'Fauteuil', 'cms_media[alt]' => 'Un fauteuil vert', 'cms_media[caption]' => 'Le fauteuil', 'cms_media[tags]' => 'salon, vert']);
        $this->describeFromTheSheet($image, $second, ['cms_media[title]' => 'Armchair', 'cms_media[alt]' => 'A green armchair']);

        $inFirst = $this->openScreen(self::LIST.'/'.$image.'?edit_locale='.$first);
        self::assertSame('Fauteuil', $inFirst->filterXPath('//input[@name="cms_media[title]"]')->attr('value'));
        self::assertSame('Le fauteuil', trim($inFirst->filterXPath('//textarea[@name="cms_media[caption]"]')->text('')), 'A save in the other language kept the first.');
        $inSecond = $this->openScreen(self::LIST.'/'.$image.'?edit_locale='.$second);
        self::assertSame('Armchair', $inSecond->filterXPath('//input[@name="cms_media[title]"]')->attr('value'));
        self::assertSame('A green armchair', $this->altOnTheSheet($image, $second));
        self::assertSame('Un fauteuil vert', $this->altOnTheSheet($image, $first));
        self::assertStringContainsString('salon', (string) $inFirst->filterXPath('//input[@name="cms_media[tags]"]')->attr('value'));

        $badges = $inSecond->filterXPath('//*[@data-testid="cms-media-descriptions"]//a');
        self::assertGreaterThanOrEqual(2, $badges->count(), 'One badge per language of the site.');
        self::assertSame(2, $badges->filterXPath('//a[@data-state="described"]')->count());
        self::assertSame(1, $inSecond->filterXPath('//*[@data-testid="cms-media-descriptions"]//a[@aria-current]')->count());
        foreach ($badges->each(static fn (Crawler $badge): array => [(string) $badge->attr('data-locale'), (string) $badge->attr('href')]) as [$badgeLocale, $href]) {
            self::assertStringContainsString('edit_locale='.$badgeLocale, $href, 'Each badge opens the sheet in its own language.');
            self::assertStringNotContainsString('edit_language_id', $href);
        }
    }

    public function testTheTitleOfTheSheetIsRequiredAndAnInvalidSheetIsShownAgain(): void
    {
        [$locale] = $this->twoLocales();
        $image = $this->add(MediaFiles::raster('jpeg', name: 'invalid.jpg'));
        $form = $this->openScreen(self::LIST.'/'.$image.'?edit_locale='.$locale)->filterXPath('//input[@name="cms_media[title]"]/ancestor::form')->form();
        $values = $form->getPhpValues();
        $values['cms_media']['title'] = '';

        self::assertSame(200, $this->sendRequest('POST', $form->getUri(), $values));
        self::assertStringContainsString('cms_media[title]', $this->lastBody());
    }

    public function testAnImageIsDeletedFromItsSheetAndNotWhileAPageUsesIt(): void
    {
        [$locale] = $this->twoLocales();
        $used = $this->add(MediaFiles::raster('jpeg', name: 'used.jpg'));
        $free = $this->add(MediaFiles::raster('jpeg', name: 'free.jpg'));
        $page = $this->givenAPageUsing($used, 'Uses the image');

        $this->sendRequest('POST', self::LIST.'/'.$used.'/delete?edit_locale='.$locale, ['_token' => $this->tokenOf(self::LIST.'/'.$used.'?edit_locale='.$locale)]);
        self::assertSame(302, $this->lastStatus());
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->count(), 'The refusal is said.');
        self::assertContains($used, $this->cardIds($this->openScreen(self::LIST)), 'Still there.');

        $sheet = $this->openScreen(self::LIST.'/'.$used.'?edit_locale='.$locale);
        self::assertStringContainsString('/admin/cms/pages/'.$page, $sheet->filterXPath('//main')->html(''), 'The sheet names the page that uses it.');

        $this->sendRequest('POST', self::LIST.'/'.$free.'/delete?edit_locale='.$locale, ['_token' => $this->tokenOf(self::LIST.'/'.$free.'?edit_locale='.$locale)]);
        self::assertSame(302, $this->lastStatus());
        self::assertNotContains($free, $this->cardIds($this->openScreen(self::LIST)));
        self::assertSame(404, $this->statusOf('GET', self::LIST.'/'.$free), 'The sheet of a deleted image is not found.');
    }

    public function testTheBulkActionsTagMarkDecorativeAndDeleteWhatIsNotUsed(): void
    {
        [$locale] = $this->twoLocales();
        $one = $this->add(MediaFiles::raster('jpeg', name: 'bulk-one.jpg'));
        $two = $this->add(MediaFiles::raster('png', name: 'bulk-two.png'));
        $used = $this->add(MediaFiles::raster('png', name: 'bulk-used.png'));
        $this->givenAPageUsing($used, 'Bulk page');
        $token = $this->tokenOf(self::LIST);

        $this->sendRequest('POST', self::LIST.'/bulk?edit_locale='.$locale, ['_token' => $token, 'action' => 'tag-add', 'tag' => 'bulkTag', 'images' => [(string) $one, (string) $two]]);
        self::assertSame(302, $this->lastStatus());
        self::assertStringContainsString('edit_locale='.$locale, $this->lastLocation(), 'Back to the list in the language being edited.');
        self::assertStringStartsWith(self::LIST.'?', $this->lastLocation());
        self::assertSame([$two, $one], $this->cardIds($this->openScreen(self::LIST.'?tag=bulkTag')), 'Both are tagged.');

        $this->sendRequest('POST', self::LIST.'/bulk?edit_locale='.$locale, ['_token' => $token, 'action' => 'tag-remove', 'tag' => 'bulkTag', 'images' => [(string) $one]]);
        self::assertSame([$two], $this->cardIds($this->openScreen(self::LIST.'?tag=bulkTag')));

        $this->sendRequest('POST', self::LIST.'/bulk?edit_locale='.$locale, ['_token' => $token, 'action' => 'decorative', 'images' => [(string) $one]]);
        self::assertSame([$one], $this->cardIds($this->openScreen(self::LIST.'?filter=decorative&edit_locale='.$locale)));

        $this->sendRequest('POST', self::LIST.'/bulk?edit_locale='.$locale, ['_token' => $token, 'action' => 'delete', 'images' => [(string) $two, (string) $used]]);
        self::assertSame(302, $this->lastStatus());
        $left = $this->cardIds($this->openScreen(self::LIST));
        self::assertNotContains($two, $left, 'The free image is deleted.');
        self::assertContains($used, $left, 'The image a page shows is kept, and the screen says so.');

        $this->sendRequest('POST', self::LIST.'/bulk?edit_locale='.$locale, ['_token' => $token, 'action' => 'tag-add', 'tag' => '', 'images' => [(string) $one]]);
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"][contains(@class, "alert-warning")]')->count(), 'A tag with no name is refused, as a warning.');
        self::assertSame([], $this->cardIds($this->openScreen(self::LIST.'?tag=bulkTag')), 'Nothing was tagged.');

        $this->sendRequest('POST', self::LIST.'/bulk?edit_locale='.$locale, ['_token' => $token, 'action' => 'delete', 'images' => []]);
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"][contains(@class, "alert-warning")]')->count(), 'Nothing selected: a warning, not a deletion of nothing.');
    }

    public function testAnSvgGoesThroughItsPreparationBeforeItEntersTheLibrary(): void
    {
        [$first, $locale] = $this->twoLocales();

        $this->sendFiles(self::LIST.'?edit_locale='.$locale, ['_token' => $this->tokenOf(self::LIST)], ['files' => [$this->svg('logo.svg', self::CLEAN_SVG)]]);
        self::assertSame(302, $this->lastStatus());
        $location = $this->lastLocation();
        self::assertSame([], $this->cardIds($this->openScreen(self::LIST)), 'Nothing enters the library by its sending.');
        self::assertMatchesRegularExpression('#^/admin/cms/media/svg/([a-f0-9]{32})\?#', $location);
        self::assertStringContainsString('edit_locale='.$locale, $location);
        preg_match('#/svg/([a-f0-9]{32})#', $location, $found);

        $screen = $this->openScreen($location);
        $this->openScreen(self::LIST.'?edit_locale='.$first);
        self::assertSame('logo.svg', trim($screen->filterXPath('//*[@data-testid="cms-svg-name"]')->text('')));
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-svg-nothing-removed"]')->count());
        self::assertStringContainsString(PageDocumentSize::human(\strlen(self::CLEAN_SVG), $locale), $screen->filterXPath('//main')->text(''), 'The weights are written in the language being edited.');

        $this->sendRequest('GET', '/admin/cms/media/svg/'.$found[1].'/original');
        self::assertSame('image/svg+xml', $this->lastContentType());
        self::assertStringContainsString('<path', $this->lastBody());
        $this->sendRequest('GET', '/admin/cms/media/svg/'.$found[1].'/result');
        self::assertSame('image/svg+xml', $this->lastContentType());

        $form = $screen->filterXPath('//*[@data-testid="cms-svg-form"]');
        $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => (string) $form->filterXPath('.//input[@name="_token"]')->attr('value'), 'action' => 'add']);
        self::assertSame(302, $this->lastStatus());
        self::assertMatchesRegularExpression('#^/admin/cms/media/\d+\?edit_locale='.$locale.'#', $this->lastLocation(), 'Added: its sheet, in the language being edited.');
        preg_match('#/media/(\\d+)#', $this->lastLocation(), $stored);
        self::assertNotSame('', $this->titleOnTheSheet((int) $stored[1], $locale), 'The file is stored in the language being edited: named after its file there.');
        self::assertSame('', $this->titleOnTheSheet((int) $stored[1], $first), 'And says nothing in the other one.');
        self::assertCount(1, $this->cardIds($this->openScreen(self::LIST)));
    }

    public function testAnSvgLeftOutIsNotStoredAndAnExpiredOneSendsBackToTheList(): void
    {
        [, $locale] = $this->twoLocales();
        $this->sendFiles(self::LIST.'?edit_locale='.$locale, ['_token' => $this->tokenOf(self::LIST)], ['files' => [$this->svg('skip.svg', self::CLEAN_SVG)]]);
        $screen = $this->openScreen($this->lastLocation());
        $this->openScreen(self::LIST.'?edit_locale='.$this->twoLocales()[0]);
        $form = $screen->filterXPath('//*[@data-testid="cms-svg-form"]');
        $this->sendRequest('POST', (string) $form->attr('action'), ['_token' => (string) $form->filterXPath('.//input[@name="_token"]')->attr('value'), 'action' => 'skip']);
        self::assertSame(302, $this->lastStatus());
        self::assertStringStartsWith(self::LIST.'?', $this->lastLocation());
        self::assertStringContainsString('edit_locale='.$locale, $this->lastLocation(), 'Left out: back to the list in the language being edited.');
        self::assertSame([], $this->cardIds($this->openScreen(self::LIST)), 'Left out: nothing stored.');

        self::assertSame(302, $this->statusOf('GET', '/admin/cms/media/svg/'.str_repeat('0', 32)), 'A file that expired sends back.');
        self::assertStringStartsWith(self::LIST, $this->lastLocation());
        self::assertSame(404, $this->statusOf('GET', '/admin/cms/media/svg/not-a-token'));
    }

    public function testAnSvgSentWithTheListScriptIsPreparedAndItsAddressIsGivenBack(): void
    {
        $answer = $this->upload([$this->svg('json.svg', self::CLEAN_SVG)]);

        self::assertSame([], $answer['stored']);
        self::assertSame('json.svg', $answer['prepared'][0]['name']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $answer['prepared'][0]['token']);
        self::assertStringContainsString('/admin/cms/media/svg/'.$answer['prepared'][0]['token'], (string) $answer['prepare']);
    }

    public function testAnIconIsRenamedAndTheNameIsTakenAway(): void
    {
        [$first, $locale] = $this->twoLocales();
        $this->sendFiles(self::LIST, ['_token' => $this->tokenOf(self::LIST)], ['files' => [$this->svg('arrow.svg', self::CLEAN_SVG)]]);
        $screen = $this->openScreen($this->lastLocation());
        $form = $screen->filterXPath('//*[@data-testid="cms-svg-form"]');
        $values = ['_token' => (string) $form->filterXPath('.//input[@name="_token"]')->attr('value'), 'action' => 'add', 'usage' => 'icon', 'icon_name' => 'arrow'];
        $this->sendRequest('POST', (string) $form->attr('action'), $values);
        self::assertSame(302, $this->lastStatus());
        preg_match('#/admin/cms/media/(\d+)#', $this->lastLocation(), $found);
        $icon = (int) $found[1];

        $this->openScreen(self::LIST.'?edit_locale='.$first);
        $sheet = $this->openScreen(self::LIST.'/'.$icon.'?edit_locale='.$locale);
        foreach (['cms-icon-rename', 'cms-icon-remove'] as $form) {
            self::assertStringContainsString('edit_locale='.$locale, (string) $sheet->filterXPath('//*[@data-testid="'.$form.'"]')->attr('action'), 'The forms of the icon keep the language: '.$form);
        }
        self::assertStringContainsString('cms:arrow', $sheet->filterXPath('//*[@data-testid="cms-media-icon-name"]')->text(''));
        self::assertSame([$icon], $this->cardIds($this->openScreen(self::LIST.'?filter=icons')), 'The icons filter lists it.');

        $rename = $sheet->filterXPath('//*[@data-testid="cms-icon-rename"]');
        $this->sendRequest('POST', (string) $rename->attr('action'), ['_token' => (string) $rename->filterXPath('.//input[@name="_token"]')->attr('value'), 'icon_name' => 'arrow-right']);
        self::assertSame(302, $this->lastStatus());
        self::assertStringContainsString('arrow-right', $this->followTheRedirect()->filterXPath('//*[@data-testid="cms-icon-rename-name"]')->attr('value') ?? '');

        $this->sendRequest('POST', self::LIST.'/'.$icon.'/icon', ['_token' => $this->tokenOf(self::LIST.'/'.$icon.'?edit_locale='.$locale), 'icon_name' => 'Not valid!']);
        self::assertGreaterThan(0, $this->followTheRedirect()->filterXPath('//*[@role="alert"]')->count(), 'A name that is not one is refused and said.');

        $this->sendRequest('POST', self::LIST.'/'.$icon.'/icon/remove', ['_token' => $this->tokenOf(self::LIST.'/'.$icon.'?edit_locale='.$locale)]);
        self::assertSame(302, $this->lastStatus());
        self::assertSame([], $this->cardIds($this->openScreen(self::LIST.'?filter=icons')), 'No longer an icon.');
        self::assertContains($icon, $this->cardIds($this->openScreen(self::LIST)), 'The image stays in the library.');
    }

    public function testThePickerAnswersInJsonWithThePageOfTheLibraryOrTheOneImageAsked(): void
    {
        $image = $this->add(MediaFiles::raster('jpeg', name: 'picked.jpg'));
        $this->describeFromTheSheet($image, $this->twoLocales()[0], ['cms_media[alt]' => 'Picked image']);

        self::assertSame(200, $this->sendRequest('GET', self::LIST.'/picker', [], $this->xhr()));
        $answer = json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame($image, $answer['items'][0]['id']);
        self::assertSame(1, $answer['total']);
        self::assertSame(1, $answer['page']);
        self::assertSame(1, $answer['pageCount']);
        self::assertFalse($answer['items'][0]['video']);
        self::assertStringContainsString('/image-library/'.$image.'/', $answer['items'][0]['url']);

        self::assertSame(200, $this->sendRequest('GET', self::LIST.'/picker?id='.$image, [], $this->xhr()));
        $one = json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([$image], array_column($one['items'], 'id'));
        self::assertSame('Picked image', $one['items'][0]['alt']);
        self::assertSame(404, $this->sendRequest('GET', self::LIST.'/picker?id=999999', [], $this->xhr()), 'An image that does not exist is not found.');
        self::assertSame(404, $this->sendRequest('GET', self::LIST.'/picker?id='.$image.'&kind=video', [], $this->xhr()), 'An image is not answered as a video.');
        self::assertSame(200, $this->sendRequest('GET', self::LIST.'/picker?kind=video', [], $this->xhr()));
        self::assertSame([], json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR)['items']);

        $video = $this->add(Mp4Videos::small('picked.mp4'));
        $this->setConversion($video, 'ready');
        self::assertSame(200, $this->sendRequest('GET', self::LIST.'/picker?kind=all', [], $this->xhr()));
        self::assertEqualsCanonicalizing([$image, $video], array_column(json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR)['items'], 'id'), 'Both kinds.');
        self::assertSame(200, $this->sendRequest('GET', self::LIST.'/picker?kind=video', [], $this->xhr()));
        self::assertSame([$video], array_column(json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR)['items'], 'id'), 'The videos only.');
        self::assertSame(200, $this->sendRequest('GET', self::LIST.'/picker', [], $this->xhr()));
        self::assertSame([$image], array_column(json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR)['items'], 'id'), 'The images, by default.');
    }

    public function testAnImageSentWithThePageFormEntersTheLibraryByTheMediaIntake(): void
    {
        $form = $this->openScreen('/admin/cms/pages/new')->filterXPath('//*[@data-testid="cms-page-save"]')->form();
        $values = $form->getPhpValues();
        $values['cms_page']['title'] = 'A page with its own image';

        self::assertSame(302, $this->sendFiles($form->getUri(), $values, ['cms_page' => ['imageUpload' => MediaFiles::raster('png', name: 'from-the-page-form.png')]]), 'The page is saved.');

        self::assertCount(1, $this->cardIds($this->openScreen(self::LIST)), 'The image is in the library.');
    }

    public function testAVideoStillConvertingIsNotOfferedByThePickerNorByTheKindFilterOfItsAnswer(): void
    {
        $video = $this->add(Mp4Videos::small('converting.mp4'));
        $this->setConversion($video, 'processing');

        self::assertSame(200, $this->sendRequest('GET', self::LIST.'/picker?kind=video', [], $this->xhr()));
        $answer = json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([], $answer['items'], 'A video that is not ready is not offered: the page would publish a file the browser may not play.');
        self::assertSame($video, $this->cardIds($this->openScreen(self::LIST.'?kind=video'))[0], 'The library lists it all the same.');
    }

    public function testAnUnknownImageIsNotFoundOnEveryRoute(): void
    {
        [$locale] = $this->twoLocales();
        $token = $this->tokenOf(self::LIST);

        self::assertSame(404, $this->statusOf('GET', self::LIST.'/999999'));
        self::assertSame(404, $this->statusOf('POST', self::LIST.'/999999/delete', ['_token' => $token]));
        self::assertSame(404, $this->statusOf('POST', self::LIST.'/999999/icon', ['_token' => $token, 'icon_name' => 'x']));
        self::assertSame(404, $this->statusOf('POST', self::LIST.'/999999/icon/remove', ['_token' => $token]));
        self::assertSame(302, $this->statusOf('POST', self::LIST.'/bulk?edit_locale='.$locale, ['_token' => $token, 'action' => 'delete', 'images' => ['999999']]), 'Nothing selected that exists: back to the list.');
        self::assertSame(404, $this->statusOf('GET', self::LIST.'/abc'));
    }

    public function testWhoMayOnlyLookAtTheMediaSeesThemAndChangesNothing(): void
    {
        [$locale] = $this->twoLocales();
        $image = $this->add(MediaFiles::raster('jpeg', name: 'looked-at.jpg'));
        $this->signInAsViewerOfTheMedia();
        $token = $this->tokenOf(self::LIST);
        $sheetToken = $this->tokenOf(self::LIST.'/'.$image.'?edit_locale='.$locale);
        $sheetForm = $this->openScreen(self::LIST.'/'.$image.'?edit_locale='.$locale)->filterXPath('//input[@name="cms_media[title]"]/ancestor::form')->form();
        $sheetValues = $sheetForm->getPhpValues();
        $sheetValues['cms_media']['title'] = 'Changed';
        $sheetValues['cms_media']['alt'] = 'Changed too';
        unset($sheetValues['cms_media']['file']);

        $describeForm = $this->openScreen(self::LIST.'/describe?edit_locale='.$locale)->filterXPath('//input[@name="media_description[alt]"]/ancestor::form')->form();
        $describeValues = $describeForm->getPhpValues();
        $describeValues['media_description']['alt'] = 'Said by a viewer';

        self::assertSame([$image], $this->cardIds($this->openScreen(self::LIST)), 'Seeing is allowed.');
        self::assertSame(200, $this->statusOf('GET', self::LIST.'/'.$image));
        self::assertSame(200, $this->statusOf('GET', self::LIST.'/picker', [], $this->xhr()));
        self::assertSame(403, $this->sendFiles(self::LIST, ['_token' => $token], ['files' => [MediaFiles::raster('png', name: 'refused.png')]]), 'No upload.');
        self::assertSame(403, $this->statusOf('POST', self::LIST.'/'.$image.'/delete', ['_token' => $sheetToken]));
        self::assertSame(403, $this->statusOf('POST', self::LIST.'/bulk', ['_token' => $token, 'action' => 'delete', 'images' => [(string) $image]]));
        self::assertSame(403, $this->statusOf('POST', self::LIST.'/bulk', ['_token' => $token, 'action' => 'decorative', 'images' => [(string) $image]]));
        self::assertSame(403, $this->statusOf('POST', self::LIST.'/bulk', ['_token' => $token, 'action' => 'tag-add', 'tag' => 'nope', 'images' => [(string) $image]]));
        self::assertSame(403, $this->statusOf('POST', $describeForm->getUri(), $describeValues), 'No description from the queue.');
        self::assertSame(403, $this->statusOf('POST', self::LIST.'/'.$image.'/icon', ['_token' => $sheetToken, 'icon_name' => 'abc']));
        self::assertSame(403, $this->statusOf('POST', self::LIST.'/'.$image.'/icon/remove', ['_token' => $sheetToken]));
        self::assertSame(403, $this->statusOf('POST', $sheetForm->getUri(), $sheetValues), 'No change of the sheet.');
        self::assertNotSame('Changed', $this->titleOnTheSheet($image, $locale));
    }

    public function testWhoMayOnlyLookAtTheMediaSeesNoButtonToWrite(): void
    {
        [$locale] = $this->twoLocales();
        $image = $this->add(MediaFiles::raster('jpeg', name: 'seen-only.jpg'));
        $write = [
            'the list takes files' => ['list', '//*[@data-testid="cms-media-upload-form"]'],
            'the list has a selection' => ['list', '//*[@data-testid="cms-media-bulk"]'],
            'a card has a box to tick' => ['list', '//input[@data-cms-media-select]'],
            'a row has a box to tick' => ['table', '//input[@data-cms-media-select]'],
            'the list has a dialog to delete' => ['list', '//dialog[@data-cms-media-bulk-dialog]'],
            'the list offers to describe' => ['list', '//*[@data-testid="cms-media-describe-start"]'],
            'the sheet saves' => ['sheet', '//form[@novalidate]//button[@type="submit"]'],
            'the sheet replaces the file' => ['sheet', '//input[@type="file"]'],
            'the sheet deletes' => ['sheet', '//form[@data-cms-media-delete]'],
            'the queue saves' => ['describe', '//*[@data-testid="cms-media-describe-save"]'],
            'the queue marks decorative' => ['describe', '//*[@data-testid="cms-media-describe-decorative"]'],
        ];
        $screens = fn (): array => [
            'list' => $this->openScreen(self::LIST),
            'table' => $this->openScreen(self::LIST.'?view=list'),
            'sheet' => $this->openScreen(self::LIST.'/'.$image.'?edit_locale='.$locale),
            'describe' => $this->openScreen(self::LIST.'/describe?edit_locale='.$locale),
        ];
        $asEditor = $screens();

        foreach ($write as $what => [$name, $xpath]) {
            self::assertGreaterThan(0, $asEditor[$name]->filterXPath($xpath)->count(), 'An editor sees it: '.$what.'.');
        }

        $this->signInAsViewerOfTheMedia();
        $asViewer = $screens();

        foreach ($write as $what => [$name, $xpath]) {
            self::assertSame(0, $asViewer[$name]->filterXPath($xpath)->count(), 'No such thing for a viewer: '.$what.'.');
        }

        self::assertSame(1, $asViewer['list']->filterXPath('//*[@data-testid="cms-media-card-'.$image.'"]')->count(), 'The library is still seen.');
    }

    public function testAWriteWithoutTheTokenOfTheScreensIsRefusedAndWritesNothing(): void
    {
        [$locale] = $this->twoLocales();
        $image = $this->add(MediaFiles::raster('jpeg', name: 'no-token.jpg'));

        self::assertSame(403, $this->statusOf('POST', self::LIST.'/'.$image.'/delete'));
        self::assertSame(403, $this->statusOf('POST', self::LIST.'/bulk', ['action' => 'delete', 'images' => [(string) $image]]));
        self::assertSame(403, $this->statusOf('POST', self::LIST.'/'.$image.'/icon/remove'));
        self::assertSame(403, $this->sendFiles(self::LIST, [], ['files' => [MediaFiles::raster('png', name: 'forged.png')]]));
        self::assertSame([$image], $this->cardIds($this->openScreen(self::LIST.'?edit_locale='.$locale)));
    }

    public function testEveryLinkAndFormOfTheMediaScreensCarriesTheLocaleBeingEdited(): void
    {
        [$first, $other] = $this->twoLocales();
        $image = $this->add(MediaFiles::raster('jpeg', name: 'links.jpg'));
        // The session may remember the language of the last screen: what is read here is the address the screen writes.
        $this->openScreen(self::LIST.'?edit_locale='.$first);

        foreach ([self::LIST.'?edit_locale='.$other, self::LIST.'?view=list&edit_locale='.$other, self::LIST.'/'.$image.'?edit_locale='.$other, self::LIST.'/describe?edit_locale='.$other] as $url) {
            $screen = $this->openScreen($url);
            $addresses = array_merge(
                $screen->filterXPath('//main//a[@href][not(@data-locale)][not(ancestor::*[contains(@data-testid, "language-switcher")])]')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
                $screen->filterXPath('//main//form[@action][not(@method="get")]')->each(static fn (Crawler $form): string => (string) $form->attr('action')),
                $screen->filterXPath('//main//*[@data-describe-url]')->each(static fn (Crawler $node): string => (string) $node->attr('data-describe-url')),
                $screen->filterXPath('//main//*[@data-prepare-url]')->each(static fn (Crawler $node): string => (string) $node->attr('data-prepare-url')),
            );
            $own = array_values(array_filter($addresses, static fn (string $address): bool => str_contains($address, '/admin/cms/media')));
            self::assertNotSame([], $own, $url);

            foreach ($own as $address) {
                self::assertStringContainsString('edit_locale='.$other, $address, $url);
                self::assertStringNotContainsString('edit_language_id', $address, $url);
            }

            foreach ($screen->filterXPath('//main//input[@name="edit_locale"]')->each(static fn (Crawler $field): string => (string) $field->attr('value')) as $value) {
                self::assertSame($other, $value, 'A hidden field of the screen keeps the language: '.$url);
            }

            self::assertSame(0, $screen->filterXPath('//*[not(ancestor-or-self::*[contains(@data-testid, "language-switcher")])][contains(@href, "edit_language_id") or contains(@action, "edit_language_id") or @name="edit_language_id"]')->count(), $url);

            if (!str_contains($url, '/media?')) {
                self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-language-switcher"]//a[@aria-current]|//*[@data-testid="bo-language-switcher"]')->count(), 'The switcher shows the language being edited: '.$url);
            }
        }

        $list = $this->openScreen(self::LIST.'?edit_locale='.$other);
        self::assertSame(1, $list->filterXPath('//main//input[@name="edit_locale"]')->count(), 'The filters keep the language in a field.');
        self::assertSame(1, $this->openScreen(self::LIST.'/'.$image.'?edit_locale='.$other)->filterXPath('//*[@data-testid="cms-media-descriptions"]//a[@data-locale="'.$other.'"][@aria-current]')->count(), 'The sheet marks the language being edited.');
    }

    /** @return list<int> */
    private function cardIds(Crawler $screen): array
    {
        $ids = array_map(
            static fn (string $testId): int => (int) substr($testId, \strlen('cms-media-card-')),
            $screen->filterXPath('//*[starts-with(@data-testid, "cms-media-card-")]')->each(static fn (Crawler $card): string => (string) $card->attr('data-testid')),
        );

        return [] !== $ids ? $ids : $this->rowIds($screen);
    }

    /** @return list<int> */
    private function rowIds(Crawler $screen): array
    {
        return array_map(
            static fn (string $testId): int => (int) substr($testId, \strlen('cms-media-row-')),
            $screen->filterXPath('//*[starts-with(@data-testid, "cms-media-row-") and not(contains(@data-testid, "alt")) and not(contains(@data-testid, "icon"))]')->each(static fn (Crawler $row): string => (string) $row->attr('data-testid')),
        );
    }

    /** The token the form of a screen carries, or the one of its head where a viewer has no form. */
    private function tokenOf(string $url): string
    {
        $screen = $this->openScreen($url);
        $inForm = $screen->filterXPath('//input[@name="_token"]');
        $token = $inForm->count() > 0 ? $inForm->first()->attr('value') : $screen->filterXPath('//meta[@name="bo-token"]')->attr('content');
        self::assertNotNull($token);

        return $token;
    }

    /**
     * Sends the files by the form of the list, as the script of the screen does (JSON), and gives the answer.
     *
     * @param list<UploadedFile> $files
     *
     * @return array<string, mixed>
     */
    private function upload(array $files): array
    {
        $this->sendFiles(self::LIST, ['_token' => $this->tokenOf(self::LIST)], ['files' => $files], $this->xhr());

        return json_decode($this->lastBody(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /** Stores one file and gives the id of the image. */
    private function add(UploadedFile $file): int
    {
        $answer = $this->upload([$file]);
        self::assertCount(1, $answer['stored'], 'The file is stored.');

        return (int) $answer['stored'][0]['id'];
    }

    /**
     * Saves the sheet of an image in a language, from the form of the screen.
     *
     * @param array<string, string> $fields by field name, `cms_media[title]`…
     */
    private function describeFromTheSheet(int $image, string $locale, array $fields): void
    {
        $form = $this->openScreen(self::LIST.'/'.$image.'?edit_locale='.$locale)->filterXPath('//input[@name="cms_media[title]"]/ancestor::form')->form();
        $values = $form->getPhpValues();

        foreach ($fields as $name => $value) {
            $key = substr($name, \strlen('cms_media['), -1);
            $values['cms_media'][$key] = $value;
        }

        unset($values['cms_media']['file']);
        self::assertSame(302, $this->sendRequest('POST', $form->getUri(), $values), 'The sheet is saved.');
        self::assertStringContainsString('edit_locale='.$locale, $this->lastLocation(), 'Back on the sheet in the language that was saved.');
        self::assertStringStartsWith(self::LIST.'/'.$image.'?', $this->lastLocation());
    }

    private function altOnTheSheet(int $image, string $locale): string
    {
        $screen = $this->openScreen(self::LIST.'/'.$image.'?edit_locale='.$locale);
        $field = $screen->filterXPath('//textarea[@name="cms_media[alt]"]');

        return trim(0 < $field->count() ? $field->text('') : (string) $screen->filterXPath('//input[@name="cms_media[alt]"]')->attr('value'));
    }

    private function titleOnTheSheet(int $image, string $locale): string
    {
        return (string) $this->openScreen(self::LIST.'/'.$image.'?edit_locale='.$locale)->filterXPath('//input[@name="cms_media[title]"]')->attr('value');
    }

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    private function statusOf(string $method, string $url, array $parameters = [], array $server = []): int
    {
        return $this->sendRequest($method, $url, $parameters, $server);
    }

    /** @return array<string, string> */
    private function xhr(): array
    {
        return ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];
    }

    private function svg(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-contract-svg-');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'image/svg+xml', null, true);
    }
}
