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

namespace App\Tests\Page;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSettings;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageListingContract;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageRowsContract;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageWritesContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The pages on a Symfony application: rows of `cms_page` and `cms_page_i18n` through DBAL, four-byte characters
 * stored as they are.
 */
final class DbalPageRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use PageListingContract;
    use PageRowsContract;
    use PageWritesContract;

    private int $lastTag = 0;

    protected function setUp(): void
    {
        // The texts and the contents go by the keys.
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
    }

    public function testFourByteCharactersAreStoredAsTheyAre(): void
    {
        $id = $this->storePage(['content_kind' => "k\u{1F600}", 'fields' => "{\"a\":\"\u{1F600}\"}"]);
        $this->storeTexts($id, 'fr_FR', ['title' => "T\u{1F600}", 'description' => "D\u{1F600}", 'canonical' => "https://example.test/\u{1F600}"]);

        self::assertSame(["k\u{1F600}", "{\"a\":\"\u{1F600}\"}"], $this->connection()->fetchNumeric('SELECT content_kind, fields FROM '.DbalPageRows::TABLE.' WHERE id = ?', [$id]));
        self::assertSame("k\u{1F600}", $this->pageRows()->find($id)?->contentKind);
        self::assertSame("T\u{1F600}", $this->pageRows()->textsIn($id, 'fr_FR')->title);
        self::assertSame("D\u{1F600}", $this->pageRows()->textsIn($id, 'fr_FR')->description);
        self::assertSame("https://example.test/\u{1F600}", $this->pageRows()->textsIn($id, 'fr_FR')->canonical);
    }

    public function testFourByteCharactersAreWrittenAsTheyAre(): void
    {
        $emoji = "\u{1F600}";
        $id = $this->pageRows()->create(new NewPage(contentKind: 'k'.$emoji, fields: '{"a":"'.$emoji.'"}'));
        $this->pageRows()->writeTexts($id, new StoredPageTexts('fr_FR', 'T'.$emoji, 's'.$emoji, null, 'C'.$emoji, 'D'.$emoji, null, null, null, null, null, null, 'https://example.test/'.$emoji, 0, 0, '{"c":"'.$emoji.'"}'), null);
        $this->pageRows()->writeSlug($id, 'en_US', 'slug'.$emoji);

        self::assertSame(['k'.$emoji, '{"a":"'.$emoji.'"}'], $this->connection()->fetchNumeric('SELECT content_kind, fields FROM '.DbalPageRows::TABLE.' WHERE id = ?', [$id]));
        self::assertSame(['T'.$emoji, 's'.$emoji, 'C'.$emoji, 'D'.$emoji, 'https://example.test/'.$emoji, '{"c":"'.$emoji.'"}'], $this->connection()->fetchNumeric('SELECT title, slug, chapo, description, canonical, translated_fields FROM '.DbalPageRows::TEXTS.' WHERE id = ? AND locale = ?', [$id, 'fr_FR']));
        self::assertSame('slug'.$emoji, $this->pageRows()->textsIn($id, 'en_US')->slug);
    }

    /** The key of the tag refuses a tag that does not exist, and the statement changes no page. */
    public function testATagThatDoesNotExistIsRefusedAndNoPageChanges(): void
    {
        $tag = $this->aTag();
        $id = $this->pageRows()->create(new NewPage(tagId: $tag, pageType: 'article'));
        $other = $this->pageRows()->create(new NewPage(tagId: $tag));
        $before = $this->pageRows()->count();

        foreach ([
            fn () => $this->pageRows()->create(new NewPage(tagId: 987654)),
            fn () => $this->pageRows()->saveSettings($id, new PageSettings(0, 'recipe', 0, 1, null, null, 987654, null, null, 5)),
            fn () => $this->pageRows()->setTag([$id, $other], 987654, 5),
            fn () => $this->pageRows()->overwrite($id, new NewPage(pageType: 'recipe', model: 2, contentKind: 'guide', tagId: 987654), 5),
        ] as $refused) {
            try {
                $refused();
                self::fail('A tag that does not exist was accepted.');
            } catch (\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException) {
            }
        }

        self::assertSame($before, $this->pageRows()->count());
        self::assertSame([$tag, $tag, 'article', null], [$this->pageRows()->find($id)?->tagId, $this->pageRows()->find($other)?->tagId, $this->pageRows()->find($id)?->pageType, $this->pageRows()->find($id)?->updatedBy]);
    }

    protected function pageRows(): PageRows
    {
        $rows = self::getContainer()->get('test.'.PageRows::class);
        self::assertInstanceOf(DbalPageRows::class, $rows);

        return $rows;
    }

    protected function storePage(array $columns = []): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, $columns);

        return (int) $this->connection()->lastInsertId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageRows::TEXTS, ['id' => $pageId, 'locale' => $locale] + $columns);
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageContentRows::TABLE, ['page_id' => $pageId, 'locale' => $locale] + $columns);
    }

    protected function aTag(): int
    {
        return (new DbalPageTagRows($this->connection()))->add('Étiquette de contrat '.++$this->lastTag.uniqid(), null, null)->id;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
