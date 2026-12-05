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

use OpenStudio\CmsBundle\Settings\SettingStore;

/**
 * The contract of the store of the settings, written once and run with each
 * adapter: a test case of the adapter uses this trait and says how its host
 * makes another language current, or answers with no request at all.
 */
trait SettingStoreContract
{
    abstract protected function store(): SettingStore;

    /**
     * Runs the read with another language current than the one the value was
     * saved in, as a visitor of the site in that language would.
     *
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    abstract protected function inAnotherLanguage(\Closure $read): mixed;

    /**
     * Runs the read with no request in the host, as a command does.
     *
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    abstract protected function withNoRequest(\Closure $read): mixed;

    public function testANameNeverSavedReadsNull(): void
    {
        self::assertNull($this->store()->get($this->aName()));
    }

    public function testAValueReadsBackByteForByte(): void
    {
        $name = $this->aName();
        $value = "Accents à l'été, a sign 🚀\nand a second line\twith a tab: {\"sections\":[\"hero\",\"faq\"]}";

        $this->store()->set($name, $value);

        self::assertSame($value, $this->store()->get($name));
    }

    public function testANameSavedEmptyReadsEmptyNotNull(): void
    {
        $name = $this->aName();

        $this->store()->set($name, '');

        self::assertSame('', $this->store()->get($name), 'Saved empty is not never saved.');
    }

    public function testASecondSaveReplacesTheFirst(): void
    {
        $name = $this->aName();

        $this->store()->set($name, 'first');
        $this->store()->set($name, 'second');

        self::assertSame('second', $this->store()->get($name));
    }

    public function testAWriteIsReadAtOnceAfterAnEarlierRead(): void
    {
        $name = $this->aName();
        $this->store()->set($name, 'before');
        self::assertSame('before', $this->store()->get($name));

        $this->store()->set($name, 'after');

        self::assertSame('after', $this->store()->get($name), 'No copy of an earlier read is served.');
    }

    public function testADeletedNameReadsNullAgain(): void
    {
        $name = $this->aName();
        $this->store()->set($name, 'kept');
        self::assertSame('kept', $this->store()->get($name));

        $this->store()->delete($name);

        self::assertNull($this->store()->get($name));
    }

    public function testDeletingANameNeverSavedDoesNothing(): void
    {
        $name = $this->aName();

        $this->store()->delete($name);

        self::assertNull($this->store()->get($name));
    }

    public function testSavingANameLeavesTheOthersAlone(): void
    {
        $one = $this->aName();
        $other = $this->aName();
        $this->store()->set($other, 'other');

        $this->store()->set($one, 'one');
        $this->store()->delete($one);

        self::assertSame('other', $this->store()->get($other));
    }

    public function testALongValueReadsBackWhole(): void
    {
        $name = $this->aName();
        // The size of a consent map or of a typography, and more.
        $value = str_repeat('{"key":"vàleur"},', 800);

        $this->store()->set($name, $value);

        self::assertSame($value, $this->store()->get($name));
    }

    public function testOneValueServesEveryLanguage(): void
    {
        $name = $this->aName();
        $this->store()->set($name, 'one value');

        self::assertSame('one value', $this->inAnotherLanguage(fn (): ?string => $this->store()->get($name)));
    }

    public function testACommandReadsTheValueTheSiteReads(): void
    {
        $name = $this->aName();
        $this->store()->set($name, 'same');

        self::assertSame('same', $this->withNoRequest(fn (): ?string => $this->store()->get($name)));
    }

    private function aName(): string
    {
        return 'contract_'.bin2hex(random_bytes(6));
    }
}
