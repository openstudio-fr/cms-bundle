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

namespace OpenStudio\CmsBundle\Tests\Contract\Address;

use OpenStudio\CmsBundle\Address\AddressTakenException;
use OpenStudio\CmsBundle\Address\Holding;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageAddressResolver;

/**
 * The contract of the store of addresses, written once and run with each
 * adapter: a test case of the adapter gives a store with no address of a
 * page, creates pages the way its host does, and lets another object of its
 * host answer on an address.
 */
trait PageAddressesContract
{
    /** The store of the host, holding no address of a page. */
    abstract protected function addresses(): PageAddresses;

    /** A new page of the host, by its id. */
    abstract protected function aPage(): int;

    /** Another object of the host answers on this address: a product, a route. */
    abstract protected function heldByAnotherObject(string $address): void;

    public function testAPageHasNoAddressBeforeOneIsWritten(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();

        self::assertNull($addresses->current($page, 'fr_FR'));
        self::assertSame([], $addresses->locales($page));
    }

    public function testAPageAnswersOnTheAddressWrittenForIt(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();

        $addresses->write($page, 'fr_FR', 'atelier/a-propos');

        self::assertSame('atelier/a-propos', $addresses->current($page, 'fr_FR'));
        $holder = $addresses->holder('atelier/a-propos');
        self::assertSame(Holding::Page, $holder->holding);
        self::assertTrue($holder->isOf($page, 'fr_FR'));
    }

    public function testAPageHasOneAddressPerLanguage(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();

        $addresses->write($page, 'fr_FR', 'a-propos');
        $addresses->write($page, 'en_US', 'about');

        self::assertSame(['a-propos', 'about'], [$addresses->current($page, 'fr_FR'), $addresses->current($page, 'en_US')]);
        self::assertSame(['en_US', 'fr_FR'], $this->sorted($addresses->locales($page)));
        self::assertNull($addresses->current($page, 'it_IT'));
    }

    public function testARenameKeepsTheFormerAddressAnsweringWithARedirection(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();

        $addresses->write($page, 'fr_FR', 'contact');
        $addresses->write($page, 'fr_FR', 'nous-ecrire');

        self::assertSame('nous-ecrire', $addresses->current($page, 'fr_FR'));
        self::assertSame(['fr_FR'], $addresses->locales($page), 'A former address is not one more language.');
        $former = $addresses->holder('contact');
        self::assertSame(Holding::Former, $former->holding);
        self::assertTrue($former->isOf($page, 'fr_FR'));
        self::assertSame('nous-ecrire', (new PageAddressResolver($addresses))->resolve('/contact')?->redirectTo);
    }

    public function testAnAddressRenamedTwiceLeadsToTheCurrentOneInOneHop(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();

        $addresses->write($page, 'fr_FR', 'contact');
        $addresses->write($page, 'fr_FR', 'nous-ecrire');
        $addresses->write($page, 'fr_FR', 'ecrivez-nous');

        $resolver = new PageAddressResolver($addresses);
        self::assertSame('ecrivez-nous', $resolver->resolve('/contact')?->redirectTo);
        self::assertSame('ecrivez-nous', $resolver->resolve('/nous-ecrire')?->redirectTo);
    }

    public function testWritingTheCurrentAddressAgainChangesNothing(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();

        $addresses->write($page, 'fr_FR', 'contact');
        $addresses->write($page, 'fr_FR', 'contact');

        self::assertSame('contact', $addresses->current($page, 'fr_FR'));
        self::assertNull((new PageAddressResolver($addresses))->resolve('/contact')?->redirectTo, 'Served, not sent to itself.');
    }

    public function testAPageTakesBackAnAddressItHadBefore(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();

        $addresses->write($page, 'fr_FR', 'contact');
        $addresses->write($page, 'fr_FR', 'nous-ecrire');
        $addresses->write($page, 'fr_FR', 'contact');

        self::assertSame('contact', $addresses->current($page, 'fr_FR'));
        self::assertSame(Holding::Former, $addresses->holder('nous-ecrire')->holding);
        self::assertSame('contact', (new PageAddressResolver($addresses))->resolve('/nous-ecrire')?->redirectTo);
    }

    public function testTheAddressOfAnotherPageIsRefused(): void
    {
        $addresses = $this->addresses();
        $first = $this->aPage();
        $second = $this->aPage();
        $addresses->write($first, 'fr_FR', 'contact');

        try {
            $addresses->write($second, 'fr_FR', 'contact');
            self::fail('Two pages answered on one address.');
        } catch (AddressTakenException $taken) {
            self::assertTrue($taken->holder->isOf($first, 'fr_FR'));
        }

        self::assertSame('contact', $addresses->current($first, 'fr_FR'));
        self::assertNull($addresses->current($second, 'fr_FR'));
    }

    public function testTheAddressOfTheSamePageInAnotherLanguageIsRefused(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'contact');

        $this->expectException(AddressTakenException::class);

        $addresses->write($page, 'en_US', 'contact');
    }

    public function testAnAddressAnotherObjectAnswersOnIsRefused(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $this->heldByAnotherObject('boutique/chaussures');

        self::assertSame(Holding::OtherObject, $addresses->holder('boutique/chaussures')->holding);
        self::assertNull((new PageAddressResolver($addresses))->resolve('/boutique/chaussures'), 'Not a page: the host answers.');

        $this->expectException(AddressTakenException::class);

        $addresses->write($page, 'fr_FR', 'boutique/chaussures');
    }

    public function testAFormerAddressOfAnotherPageMayBeTaken(): void
    {
        $addresses = $this->addresses();
        $first = $this->aPage();
        $second = $this->aPage();
        $addresses->write($first, 'fr_FR', 'contact');
        $addresses->write($first, 'fr_FR', 'nous-ecrire');

        $addresses->write($second, 'fr_FR', 'contact');

        self::assertSame('contact', $addresses->current($second, 'fr_FR'));
        self::assertSame('nous-ecrire', $addresses->current($first, 'fr_FR'));
        $resolved = (new PageAddressResolver($addresses))->resolve('/contact');
        self::assertSame([$second, 'fr_FR', null], [$resolved?->pageId, $resolved?->locale, $resolved?->redirectTo]);
    }

    public function testAnAddressIsMatchedByteForByte(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'contact');

        self::assertSame(Holding::Nobody, $addresses->holder('Contact')->holding, 'No case folding.');
        self::assertSame(Holding::Nobody, $addresses->holder('contact/')->holding, 'The trailing slash is part of it.');
        self::assertSame(Holding::Nobody, $addresses->holder('contacts')->holding);
        self::assertNull((new PageAddressResolver($addresses))->resolve('/CONTACT'));
    }

    public function testAnAddressWithACapitalLetterIsRefused(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();

        foreach (['Contact', 'atelier/CÉRAMIQUE.html'] as $refused) {
            try {
                $addresses->write($page, 'fr_FR', $refused);
                self::fail(\sprintf('"%s" was stored: a host that folds case would serve it on another address than the one stored.', $refused));
            } catch (\InvalidArgumentException $exception) {
                self::assertNotInstanceOf(AddressTakenException::class, $exception);
            }
        }

        self::assertNull($addresses->current($page, 'fr_FR'));
    }

    public function testAnAccentedAddressIsStoredAsTypedAndFoundEncodedOnTheWire(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();
        $addresses->write($page, 'fr_FR', 'café-crème.html');

        self::assertSame('café-crème.html', $addresses->current($page, 'fr_FR'));
        self::assertSame($page, (new PageAddressResolver($addresses))->resolve('/caf%C3%A9-cr%C3%A8me.html')?->pageId);
    }

    public function testAnAddressIsAtMost255Bytes(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();

        $addresses->write($page, 'fr_FR', str_repeat('a', 255));
        self::assertSame(str_repeat('a', 255), $addresses->current($page, 'fr_FR'));

        foreach ([str_repeat('b', 256), str_repeat('é', 128)] as $tooLong) {
            try {
                $addresses->write($page, 'fr_FR', $tooLong);
                self::fail(\sprintf('An address of %d bytes was stored.', \strlen($tooLong)));
            } catch (\InvalidArgumentException $refused) {
                self::assertNotInstanceOf(AddressTakenException::class, $refused);
            }
        }

        self::assertSame(str_repeat('a', 255), $addresses->current($page, 'fr_FR'), 'A refused address leaves the page where it was.');
    }

    public function testAnEmptyAddressOrOneStartingWithASlashIsRefused(): void
    {
        $addresses = $this->addresses();
        $page = $this->aPage();

        foreach (['', '/contact'] as $refused) {
            try {
                $addresses->write($page, 'fr_FR', $refused);
                self::fail(\sprintf('"%s" was stored.', $refused));
            } catch (\InvalidArgumentException) {
                self::assertNull($addresses->current($page, 'fr_FR'));
            }
        }
    }

    public function testTheCurrentAddressesOfManyPagesAreReadAtOnce(): void
    {
        $addresses = $this->addresses();
        [$first, $second, $none] = [$this->aPage(), $this->aPage(), $this->aPage()];
        $addresses->write($first, 'fr_FR', 'contact');
        $addresses->write($first, 'fr_FR', 'nous-ecrire');
        $addresses->write($second, 'fr_FR', 'atelier');
        $addresses->write($second, 'en_US', 'workshop');

        $current = $addresses->currentOf([$first, $second, $none], 'fr_FR');
        ksort($current);

        self::assertSame([$first => 'nous-ecrire', $second => 'atelier'], $current);
        self::assertSame([], $addresses->currentOf([], 'fr_FR'));
    }

    public function testRemovingAPageRemovesItsAddressesAndTheirRedirections(): void
    {
        $addresses = $this->addresses();
        [$gone, $kept] = [$this->aPage(), $this->aPage()];
        $addresses->write($gone, 'fr_FR', 'contact');
        $addresses->write($gone, 'fr_FR', 'nous-ecrire');
        $addresses->write($gone, 'en_US', 'write-to-us');
        $addresses->write($kept, 'fr_FR', 'atelier');

        $removed = $addresses->removeOfPages([$gone]);

        self::assertSame(3, $removed->total);
        foreach (['contact', 'nous-ecrire', 'write-to-us'] as $address) {
            self::assertSame(Holding::Nobody, $addresses->holder($address)->holding, $address);
        }
        self::assertSame([], $addresses->locales($gone));
        self::assertSame('atelier', $addresses->current($kept, 'fr_FR'));
        self::assertNull((new PageAddressResolver($addresses))->resolve('/contact'), 'A 404, not a redirection to nowhere.');
    }

    public function testRemovingEveryPageLeavesTheOtherObjects(): void
    {
        $addresses = $this->addresses();
        [$first, $second] = [$this->aPage(), $this->aPage()];
        $addresses->write($first, 'fr_FR', 'contact');
        $addresses->write($first, 'fr_FR', 'nous-ecrire');
        $addresses->write($second, 'fr_FR', 'atelier');
        $this->heldByAnotherObject('boutique/chaussures');

        $removed = $addresses->removeOfAllPages();

        self::assertGreaterThanOrEqual(3, $removed->total);
        self::assertSame([], $addresses->currentOf([$first, $second], 'fr_FR'));
        self::assertSame(Holding::Nobody, $addresses->holder('contact')->holding);
        self::assertSame(Holding::OtherObject, $addresses->holder('boutique/chaussures')->holding);
    }

    public function testAPathNoPageAnswersOnResolvesToNothing(): void
    {
        $resolver = new PageAddressResolver($this->addresses());

        self::assertNull($resolver->resolve('/nulle-part'));
        self::assertNull($resolver->resolve('/'));
        self::assertNull($resolver->resolve('/'.str_repeat('a', 300)));
    }

    /**
     * @param list<string> $locales
     *
     * @return list<string>
     */
    private function sorted(array $locales): array
    {
        sort($locales);

        return $locales;
    }
}
