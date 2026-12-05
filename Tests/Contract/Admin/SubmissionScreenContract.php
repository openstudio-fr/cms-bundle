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

use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\Storage\SubmissionCriteria;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionValues;
use OpenStudio\CmsBundle\Security\AccessLevel;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The answers of a form, requested over HTTP through the whole kernel: the list and its filters, the summary, the export
 * read whole, the status and the deletion of an answer, and the right to the answers, which is not the right to the form.
 */
trait SubmissionScreenContract
{
    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function followTheRedirect(): Crawler;

    abstract protected function lastLocation(): string;

    /** The whole body of the last answer, a streamed one included. */
    abstract protected function lastBody(): string;

    abstract protected function lastHeader(string $name): string;

    abstract protected function signInWithAccess(string $resource, AccessLevel $access): void;

    abstract protected function formRows(): FormRows;

    abstract protected function submissionRows(): SubmissionRows;

    /** @return array{string, string} */
    abstract protected function twoLocales(): array;

    /** Starts to record what the activity log is given. */
    abstract protected function beginActivityLog(): void;

    /** @return list<array{action: string, message: string, resource: string}> what the activity log was given since */
    abstract protected function activityLogged(): array;

    public function testTheListShowsTheAnswersAndTheFiltersNarrowThem(): void
    {
        $form = $this->givenForm('answers-list');
        $ann = $this->givenAnswer($form, 'ann@example.test', 'Ann');
        $bob = $this->givenAnswer($form, 'bob@example.test', 'Bob');
        $this->submissionRows()->changeStatus($form, [$bob], 'archived');
        $url = \sprintf('/admin/cms/forms/%d/submissions', $form);

        $list = $this->openScreen($url);
        self::assertSame(1, $list->filterXPath(\sprintf('//*[@data-testid="cms-submission-%d"]', $ann))->count());
        self::assertSame(0, $list->filterXPath(\sprintf('//*[@data-testid="cms-submission-%d"]', $bob))->count(), 'The current tab leaves the archived answer out.');
        self::assertStringStartsWith('1', trim($list->filterXPath('//*[@data-testid="cms-submissions-total"]')->text('')));

        $archived = $this->openScreen($url.'?status=archived');
        self::assertSame(1, $archived->filterXPath(\sprintf('//*[@data-testid="cms-submission-%d"]', $bob))->count());
        self::assertSame(0, $archived->filterXPath(\sprintf('//*[@data-testid="cms-submission-%d"]', $ann))->count());

        $every = $this->openScreen($url.'?status=all&email=bob');
        self::assertSame(1, $every->filterXPath(\sprintf('//*[@data-testid="cms-submission-%d"]', $bob))->count());
        self::assertSame(0, $every->filterXPath(\sprintf('//*[@data-testid="cms-submission-%d"]', $ann))->count());
    }

    public function testTheLinksOfTheListKeepTheLanguageBeingEdited(): void
    {
        [, $second] = $this->twoLocales();
        $form = $this->givenForm('answers-links');
        $this->givenAnswer($form, 'ann@example.test', 'Ann');

        $list = $this->openScreen(\sprintf('/admin/cms/forms/%d/submissions?edit_locale=%s', $form, $second));

        self::assertStringContainsString('edit_locale='.$second, (string) $list->filterXPath('//*[@data-testid="cms-submissions-summary-link"]')->attr('href'));
        self::assertSame($second, $list->filterXPath('//*[@data-testid="cms-submissions-filters"]//input[@name="edit_locale"]')->attr('value'), 'The filters send it back.');
        self::assertStringNotContainsString('edit_language_id', $list->filterXPath('//body')->html(''));
    }

    public function testTheSummaryCountsTheAnswersByStatus(): void
    {
        $form = $this->givenForm('answers-summary');
        $this->givenAnswer($form, 'ann@example.test', 'Ann');
        $this->givenAnswer($form, 'bob@example.test', 'Bob');
        $handled = $this->givenAnswer($form, 'cy@example.test', 'Cy');
        $this->submissionRows()->changeStatus($form, [$handled], 'handled');

        $summary = $this->openScreen(\sprintf('/admin/cms/forms/%d/submissions/summary', $form));

        self::assertStringContainsString('3', $summary->filterXPath('//*[@data-testid="cms-summary-tile-shown"]')->text(''));
        self::assertStringContainsString('2', $summary->filterXPath('//*[@data-testid="cms-summary-tile-new"]')->text(''));
        self::assertStringContainsString('1', $summary->filterXPath('//*[@data-testid="cms-summary-tile-handled"]')->text(''));
    }

    public function testTheExportIsReadWholeAndLogged(): void
    {
        $form = $this->givenForm('answers-export');
        $this->givenAnswer($form, 'ann@example.test', 'Ann');
        $this->givenAnswer($form, 'bob@example.test', 'Bob');
        $this->beginActivityLog();

        self::assertSame(200, $this->sendRequest('GET', \sprintf('/admin/cms/forms/%d/submissions/export.csv', $form)));

        $csv = $this->lastBody();
        self::assertStringContainsString('ann@example.test', $csv);
        self::assertStringContainsString('bob@example.test', $csv);
        self::assertStringContainsString('Ann', $csv);
        self::assertSame(3, \count(array_filter(preg_split('/\R/', $csv) ?: [], static fn (string $line): bool => '' !== trim($line))), 'A heading and two answers.');
        self::assertStringContainsString('answers-export-submissions.csv', $this->lastHeader('Content-Disposition'));
        self::assertStringContainsString('no-store', $this->lastHeader('Cache-Control'));
        self::assertSame([['action' => 'EXPORT', 'message' => 'CMS form "answers-export": 2 submission(s) exported as csv', 'resource' => 'admin.cms.form.answers']], $this->activityLogged());

        self::assertSame(200, $this->sendRequest('GET', \sprintf('/admin/cms/forms/%d/submissions/export.json', $form)));
        self::assertStringStartsWith('application/json', $this->lastHeader('Content-Type'));
        self::assertCount(2, json_decode($this->lastBody(), true, 512, \JSON_THROW_ON_ERROR));
    }

    public function testAnAnswerIsDeletedAndTheLogNeverHoldsItsAddress(): void
    {
        $form = $this->givenForm('answers-delete');
        $ann = $this->givenAnswer($form, 'ann@example.test', 'Ann');
        $bob = $this->givenAnswer($form, 'bob@example.test', 'Bob');
        $this->beginActivityLog();

        self::assertSame(302, $this->postTheFormOf(\sprintf('/admin/cms/forms/%d/submissions', $form), \sprintf('/submissions/%d/delete', $ann)));

        self::assertNull($this->submissionRows()->find($form, $ann));
        self::assertNotNull($this->submissionRows()->find($form, $bob));
        self::assertStringContainsString('edit_locale=', $this->lastLocation());
        $entries = $this->activityLogged();
        self::assertCount(1, $entries);
        self::assertSame('DELETE', $entries[0]['action']);
        self::assertStringNotContainsString('example.test', $entries[0]['message']);
    }

    public function testTheStatusOfAnAnswerIsChanged(): void
    {
        $form = $this->givenForm('answers-status');
        $ann = $this->givenAnswer($form, 'ann@example.test', 'Ann');
        $this->beginActivityLog();

        self::assertSame(302, $this->postTheFormOf(\sprintf('/admin/cms/forms/%d/submissions', $form), \sprintf('/submissions/%d/status', $ann), ['to' => 'handled']));

        self::assertSame('handled', $this->submissionRows()->find($form, $ann)?->status);
        self::assertSame('UPDATE', $this->activityLogged()[0]['action'] ?? null);

        self::assertSame(302, $this->postTheFormOf(\sprintf('/admin/cms/forms/%d/submissions', $form), \sprintf('/submissions/%d/status', $ann), ['to' => 'archived']));
        self::assertSame('archived', $this->submissionRows()->find($form, $ann)?->status, 'The status asked for is the one stored.');
    }

    public function testTheRightToTheAnswersIsNotTheRightToTheForms(): void
    {
        $form = $this->givenForm('answers-rights');
        $this->givenAnswer($form, 'ann@example.test', 'Ann');
        $answers = \sprintf('/admin/cms/forms/%d/submissions', $form);

        $this->signInWithAccess('admin.cms.form', AccessLevel::View);
        self::assertSame(200, $this->sendRequest('GET', '/admin/cms/forms'));
        self::assertSame(403, $this->sendRequest('GET', $answers), 'Seeing the forms is not seeing what people wrote.');

        $this->signInWithAccess('admin.cms.form.answers', AccessLevel::View);
        self::assertSame(200, $this->sendRequest('GET', $answers));
        self::assertSame(200, $this->sendRequest('GET', $answers.'/summary'));
        self::assertSame(403, $this->sendRequest('GET', $answers.'/export.csv'), 'Reading the answers is not exporting them.');
        $ann = $this->submissionRows()->page($form, new SubmissionCriteria(), 1, 10)[0]->id;
        $token = (string) $this->openScreen($answers)->filterXPath('//meta[@name="bo-token"]')->attr('content');
        $server = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_X_CSRF_TOKEN' => $token];
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d/delete', $answers, $ann), [], $server), 'Reading the answers is not deleting them.');
        self::assertSame(403, $this->sendRequest('POST', \sprintf('%s/%d/status', $answers, $ann), ['to' => 'handled'], $server));
        self::assertSame(403, $this->sendRequest('POST', $answers.'/bulk', ['action' => 'delete', 'submissions' => [$ann]], $server));
        self::assertSame('new', $this->submissionRows()->find($form, $ann)?->status);
        $list = $this->openScreen($answers);
        self::assertSame(0, $list->filterXPath('//a[contains(@href, "/export.")]')->count(), 'No link to export for who may not.');
    }

    public function testAFormThatDoesNotExistHasNoAnswers(): void
    {
        self::assertSame(404, $this->sendRequest('GET', '/admin/cms/forms/999999999/submissions/summary'));
    }

    private function givenForm(string $code): int
    {
        return $this->formRows()->addForm(new FormValues(code: $code, retentionDays: 30), [$this->twoLocales()[0] => new FormTexts(title: $code)]);
    }

    private function givenAnswer(int $formId, string $email, string $name): int
    {
        return $this->submissionRows()->add($formId, new SubmissionValues(
            $this->twoLocales()[0],
            $email,
            json_encode([['name' => 'name', 'type' => 'text', 'label' => 'Name', 'value' => $name]], \JSON_THROW_ON_ERROR),
            null,
        ));
    }

    /**
     * Posts the form of the screen whose action ends with the given path, with the token it carries.
     *
     * @param array<string, string> $more
     */
    private function postTheFormOf(string $screen, string $actionEnd, array $more = []): int
    {
        $forms = $this->openScreen($screen.'?status=all')->filterXPath('//form')->reduce(
            static fn (Crawler $form): bool => str_ends_with((string) parse_url((string) $form->attr('action'), \PHP_URL_PATH), $actionEnd),
        );
        self::assertGreaterThan(0, $forms->count(), 'No form of the screen posts to '.$actionEnd);

        return $this->sendRequest('POST', (string) $forms->first()->attr('action'), [...$more, '_token' => (string) $forms->first()->filterXPath('descendant-or-self::input[@name="_token"]')->attr('value')]);
    }
}
