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

namespace OpenStudio\CmsBundle\ImportExport\Step;

use OpenStudio\CmsBundle\ImportExport\Archive\FileRefusedException;
use OpenStudio\CmsBundle\ImportExport\Archive\ReceivedFiles;
use OpenStudio\CmsBundle\ImportExport\Archive\SiteArchive;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\Locale\TranslatableText;
use OpenStudio\CmsBundle\Settings\FontStacks;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\Style\StyleChoices;
use OpenStudio\CmsBundle\Settings\Style\ThemeSettings;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The colours and the typography of a file, with the fonts its archive brings. They are published as from their screen:
 * the version online here before the import comes back in one click.
 */
final readonly class StylesStep
{
    public function __construct(
        private SiteStyles $styles,
        private SiteFonts $fonts,
        private ThemeSettings $theme,
        private FontStacks $stacks,
    ) {
    }

    public function import(SiteDocument $document, ImportReport $report, ReceivedFiles $files): void
    {
        $values = $document->styles();

        // A file written before the styles says nothing of them: those of this site stay.
        if (null === $values) {
            return;
        }

        $choices = StyleChoices::fromArray($values, $this->stacks)->limitedTo(array_keys($this->theme->all()));
        $leftOut = \count($values) - \count($choices->values);

        if ($leftOut > 0) {
            $report->warn('%d style(s) of the file have no place in the theme of this site: they were left out.', $leftOut);
        }

        // Named all at once: a font brought under another name never meets one of the file that has it.
        $names = [];

        foreach ($choices->fontFiles() as $file) {
            $names[$file] = $this->bring($file, $document->fonts()[$file] ?? null, $report, $files);
        }

        if ($this->styles->publish($choices->withFontFiles($names))) {
            $report->replaced('styles');
        }
    }

    /** Takes back the files written for settings that were rolled back. */
    public function discard(ReceivedFiles $files): void
    {
        foreach ($files->fontNames() as $name) {
            $this->fonts->delete($name);
        }
    }

    /**
     * The name of the font on this site, or null when it is not here and nothing brings it.
     *
     * @param ?array{path: string, sha256: string} $entry
     */
    private function bring(string $file, ?array $entry, ImportReport $report, ReceivedFiles $files): ?string
    {
        if (null === $entry || null === $files->archive) {
            if ($this->fonts->has($file)) {
                return $file;
            }

            $report->warn('The font "%s" is not on this site: what it wrote keeps the font of the theme.', $file);

            return null;
        }

        $here = $this->fonts->withContent($entry['sha256']);

        if (null !== $here) {
            return $here;
        }

        try {
            $received = $files->archive->fetch(SiteArchive::FONTS, $entry['path'], $entry['sha256'], SiteFonts::MAXIMUM_BYTES);
        } catch (FileRefusedException $exception) {
            $report->warn('The font "%s" was left out: %s', $file, TranslatableText::of($exception->refusal->message()));

            return null;
        }

        try {
            if (!SiteFonts::isFont($received)) {
                $report->warn('The font "%s" was left out: %s', $file, TranslatableText::of('its content is not the one of a WOFF2 font.'));

                return null;
            }

            $report->created('fonts');

            if ($files->simulated) {
                return $file;
            }

            // In test mode, the class takes a file no request sent.
            $name = $this->fonts->store(new UploadedFile($received, $file, test: true));
            $files->wroteFont($name);

            return $name;
        } finally {
            (new Filesystem())->remove($received);
        }
    }
}
