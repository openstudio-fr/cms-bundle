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

namespace OpenStudio\CmsBundle\Tests\Unit\Form\Admin;

use OpenStudio\CmsBundle\Form\Admin\CmsFormWriter;
use OpenStudio\CmsBundle\Form\Admin\FieldData;
use OpenStudio\CmsBundle\Form\Admin\FormSettings;
use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\RetentionPolicy;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Partial\Definition\FormPartial;
use OpenStudio\CmsBundle\Partial\PartialCache;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Storage\TransactionBoundary;
use OpenStudio\CmsBundle\Storage\Transactions;
use OpenStudio\CmsBundle\Tests\Support\InMemoryActivityLog;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFormRows;
use OpenStudio\CmsBundle\Tests\Support\RecordingCachePurger;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * What travels with a write to a form, in the core: the pages showing the form stop being served as they were, and the
 * activity log says what was done, both once the unit of work has committed.
 */
final class CmsFormWriterTest extends TestCase
{
    private InMemoryFormRows $rows;

    private InMemoryActivityLog $log;

    private RecordingCachePurger $purged;

    private Transactions $transactions;

    private CmsFormWriter $writer;

    protected function setUp(): void
    {
        $this->rows = new InMemoryFormRows();
        $this->log = new InMemoryActivityLog();
        $this->purged = new RecordingCachePurger();
        $this->transactions = new Transactions(new class implements TransactionBoundary {
            public function begin(): void
            {
            }

            public function commit(): void
            {
            }

            public function rollBack(): void
            {
            }
        });
        $http = new CachePurger([$this->purged], new NullLogger());
        $this->writer = new CmsFormWriter($this->rows, new PartialCache(new TagAwareAdapter(new ArrayAdapter()), $http), $this->log, $this->transactions);
    }

    public function testEveryGestureIsLoggedUnderItsActionAndThePagesShowingTheFormAreDropped(): void
    {
        $id = $this->writer->save(null, 'en_US', $this->settings('contact'));
        $form = $this->rows->form($id);
        self::assertNotNull($form);
        $first = $this->writer->saveField($form, null, 'en_US', new FieldData(FieldType::Text, 'first', 'First', false, '', '', '', 0));
        $second = $this->writer->saveField($form, null, 'en_US', new FieldData(FieldType::Text, 'second', 'Second', false, '', '', '', 0));
        $firstField = $this->rows->field($id, $first);
        $secondField = $this->rows->field($id, $second);
        self::assertNotNull($firstField);
        self::assertNotNull($secondField);
        $this->writer->moveField($form, $secondField, -1);
        $this->writer->deleteField($form, $firstField);
        $this->writer->delete($form);

        self::assertSame(
            [
                ['CREATE', 'CMS form "contact" saved'],
                ['CREATE', 'CMS form "contact": field "first" saved'],
                ['CREATE', 'CMS form "contact": field "second" saved'],
                ['UPDATE', 'CMS form "contact": field "second" moved'],
                ['DELETE', 'CMS form "contact": field "first" removed'],
                ['DELETE', 'CMS form "contact" deleted'],
            ],
            array_map(static fn (array $entry): array => [$entry['action'], $entry['message']], $this->log->entries),
        );
        self::assertSame([CmsResources::FORM], array_values(array_unique(array_column($this->log->entries, 'resource'))));
        self::assertSame(array_fill(0, 6, CacheTags::partial(FormPartial::NAME)), $this->purged->purged, 'Each write drops the pages that show a form.');
    }

    public function testNothingTravelsWhenTheUnitOfWorkFails(): void
    {
        try {
            $this->transactions->run(function (): void {
                $this->writer->save(null, 'en_US', $this->settings('contact'));

                throw new \RuntimeException('The unit failed.');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame([], $this->log->entries);
        self::assertSame([], $this->purged->purged);
    }

    public function testACodeAnotherFormHoldsIsRefusedWithAMessageNotAnError(): void
    {
        $this->writer->save(null, 'en_US', $this->settings('contact'));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Another form already uses this code.');

        $this->writer->save(null, 'en_US', $this->settings('contact'));
    }

    public function testAFieldNameAnotherFieldOfTheFormHoldsIsRefused(): void
    {
        $id = $this->writer->save(null, 'en_US', $this->settings('contact'));
        $form = $this->rows->form($id);
        self::assertNotNull($form);
        $this->writer->saveField($form, null, 'en_US', new FieldData(FieldType::Text, 'name', 'Name', false, '', '', '', 0));

        $this->expectException(\DomainException::class);

        $this->writer->saveField($form, null, 'en_US', new FieldData(FieldType::Text, 'name', 'Again', false, '', '', '', 0));
    }

    public function testTheRetentionIsKeptWithinItsBounds(): void
    {
        $below = $this->writer->save(null, 'en_US', $this->settings('below', -5));
        $above = $this->writer->save(null, 'en_US', $this->settings('above', 99999));
        $within = $this->writer->save(null, 'en_US', $this->settings('within', 30));

        self::assertSame(RetentionPolicy::DEFAULT_DAYS, $this->rows->form($below)?->retentionDays);
        self::assertSame(RetentionPolicy::MAX_DAYS, $this->rows->form($above)?->retentionDays);
        self::assertSame(30, $this->rows->form($within)?->retentionDays);
    }

    public function testTheFieldsAreArrangedInTheOrderAMoveAsks(): void
    {
        $id = $this->writer->save(null, 'en_US', $this->settings('order'));
        $form = $this->rows->form($id);
        self::assertNotNull($form);
        $first = $this->writer->saveField($form, null, 'en_US', new FieldData(FieldType::Text, 'first', 'First', false, '', '', '', 0));
        $second = $this->writer->saveField($form, null, 'en_US', new FieldData(FieldType::Text, 'second', 'Second', false, '', '', '', 0));

        $this->writer->moveField($form, $this->rows->field($id, $second) ?? throw new \LogicException(), -1);

        self::assertSame(['second', 'first'], array_map(static fn ($field): string => $field->name, $this->rows->fields($id)));
        self::assertNotSame($first, $second);
    }

    private function settings(string $code, int $retention = 30): FormSettings
    {
        return new FormSettings($code, true, '', true, $retention, false, null, false, 'Title', '', '', '', '', '', '');
    }
}
