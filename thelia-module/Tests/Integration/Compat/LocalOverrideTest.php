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

namespace TheliaCMS\Tests\Integration\Compat;

use OpenStudio\CmsBundle\Form\Admin\CmsFormWriter;
use OpenStudio\CmsBundle\Form\Admin\FormSettings;
use OpenStudio\CmsBundle\Form\FormCatalog;
use OpenStudio\CmsBundle\Form\Front\FormSubmission;
use OpenStudio\CmsBundle\Form\Front\SubmissionOutcomeKind;
use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Thelia\Core\Translation\Overlay\TranslationOverlayWriter;
use Thelia\Model\Map\ProductTableMap;
use Twig\Environment;

/**
 * A shop that overrides a text of the core in `local/I18n/symfony/<domain>.<locale>.yaml`, measured from the outside: the override is
 * written through the public writer of Thelia, a kernel is booted after it (the writer drops the compiled catalogues, the next
 * request reads the new wording), and the text is read where a visitor reads it, from a Twig template and from a `trans()` of the PHP
 * of the core, under `openstudio_cms` and under `theliacms`.
 *
 * The override a test writes is removed in `tearDown()`; nothing is left in `local/I18n/symfony/`.
 */
#[RunClassInSeparateProcess]
final class LocalOverrideTest extends BootsItsOwnKernel
{
    /** A text of the core, shown in Twig by the filter `trans` and by PHP (`FormSubmission`) when a form is closed. */
    private const string CLOSED = 'This form is closed and no longer accepts messages.';

    /** The language of the visitor in the PHP case: the kernel of the tests has no request that says another. */
    private const string LOCALE = 'en_US';

    /** @var list<array{string, string}> the domain and the locale of each override written */
    private array $overridden = [];

    protected static function kernelClass(): string
    {
        return CompatKernel::class;
    }

    protected function tearDown(): void
    {
        $writer = static::getContainer()->get(TranslationOverlayWriter::class);

        foreach ($this->overridden as [$domain, $locale]) {
            $writer->write($domain, $locale, [self::CLOSED => null]);
        }

        $this->overridden = [];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function domains(): iterable
    {
        yield 'openstudio_cms' => ['openstudio_cms'];
        yield 'theliacms' => ['theliacms'];
    }

    #[DataProvider('domains')]
    public function testWhatATwigTemplateReadsOfAnOverrideUnderTheDomain(string $domain): void
    {
        $french = require BundleFiles::path('translations/openstudio_cms.fr_FR.php');
        self::assertNotSame(self::CLOSED, $french[self::CLOSED]);

        // Before the override: the text of the core in French, under the new domain and under the old one.
        self::assertSame($french[self::CLOSED], $this->rendered($domain));

        $this->override($domain, 'fr_FR', 'Overridden for Twig under '.$domain);

        self::assertSame('Overridden for Twig under '.$domain, $this->rendered($domain), 'The override reaches the filter `trans` of Twig, in both domains.');
    }

    private function rendered(string $domain): string
    {
        return static::getContainer()->get(Environment::class)
            ->createTemplate('{{ message|trans({}, domain, locale) }}')
            ->render(['message' => self::CLOSED, 'domain' => $domain, 'locale' => 'fr_FR']);
    }

    /**
     * Measured, not wished: the `trans()` of the PHP of the core goes through the translator of Thelia, which the overlay of the
     * shop does not reach (the changelog of Thelia says so), and asks the domain `openstudio_cms` only. A shop override of a text
     * the core says from PHP (the refusals of a form, the messages of a flash) does not apply, in either domain. The case is kept
     * so that the day Thelia changes it, this test goes red and the docs are corrected (`upgrading.md`).
     */
    #[DataProvider('domains')]
    public function testTheTransOfThePhpOfTheCoreDoesNotReadAnOverrideInEitherDomain(string $domain): void
    {
        $this->override($domain, self::LOCALE, 'Overridden for PHP under '.$domain);

        self::assertSame(self::CLOSED, $this->closedFormMessage($domain));
    }

    private function override(string $domain, string $locale, string $text): void
    {
        static::getContainer()->get(TranslationOverlayWriter::class)->write($domain, $locale, [self::CLOSED => $text]);
        $this->overridden[] = [$domain, $locale];

        // The next request reads the new wording: a kernel booted after the write is that request.
        static::ensureKernelShutdown();
        static::bootKernel();
    }

    /** A form that is closed answers with the text of the core, said through the `trans()` of the PHP of the core. */
    private function closedFormMessage(string $domain): string
    {
        $container = static::getContainer();
        $connection = Propel::getConnection(ProductTableMap::DATABASE_NAME);
        $connection->beginTransaction();

        try {
            $code = 'override-'.$domain.'-'.bin2hex(random_bytes(3));
            $container->get(CmsFormWriter::class)->save(null, self::LOCALE, new FormSettings(
                code: $code,
                active: false,
                recipients: '',
                storeSubmissions: true,
                retentionDays: 365,
                sendReceipt: false,
                privacyPolicyPageId: null,
                leadEvent: false,
                title: 'Closed',
                description: '',
                submitLabel: '',
                successMessage: '',
                legalNotice: '',
                receiptSubject: '',
                receiptBody: '',
            ));
            self::assertNotNull($container->get(FormCatalog::class)->record($code));

            $request = Request::create('/cms-form/'.$code, 'POST');
            $request->setSession(new Session(new MockArraySessionStorage()));
            $container->get(RequestStack::class)->push($request);

            try {
                $outcome = $container->get(FormSubmission::class)->submit($request, $code, []);
            } finally {
                $container->get(RequestStack::class)->pop();
            }
        } finally {
            $connection->rollBack();
        }

        self::assertSame(SubmissionOutcomeKind::Closed, $outcome->kind);

        return $outcome->message;
    }
}
