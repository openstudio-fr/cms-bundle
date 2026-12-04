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

namespace TheliaCMS\Generation\Admin;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentSteps;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use OpenStudio\CmsBundle\Content\Editing\TranslationSource;
use OpenStudio\CmsBundle\Content\ProvenanceMark;
use OpenStudio\CmsBundle\Generation\Admin\BriefType;
use OpenStudio\CmsBundle\Generation\Admin\ChangeType;
use OpenStudio\CmsBundle\Generation\Admin\ContentScreen;
use OpenStudio\CmsBundle\Generation\Admin\ContentScreenActions;
use OpenStudio\CmsBundle\Generation\Admin\ContentScreenTarget;
use OpenStudio\CmsBundle\Generation\Admin\ContentTargetResolver;
use OpenStudio\CmsBundle\Generation\Admin\GenerationRunner;
use OpenStudio\CmsBundle\Generation\Admin\TranslateType;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Provenance;
use OpenStudio\CmsBundle\Generation\Alongside;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationException;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\HeaderOutcome;
use OpenStudio\CmsBundle\Generation\ReferenceFile;
use OpenStudio\CmsBundle\Generation\ReferenceFileRefusal;
use OpenStudio\CmsBundle\Generation\ReferenceFileRefusedException;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Http\Admin\DraftNotice;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use TheliaCMS\Generation\Guardrail\ReferenceFileJudgeSetting;

/**
 * The content screen asking the generator, on a page or a catalogue item: the draft written from a brief, changed by
 * asking, a section rewritten, a language written from another. Each action answers on two addresses, the page's
 * (`/admin/cms/pages/{id}/content`) and the item's (`/admin/cms/catalogue/{type}/{id}/content`); `$type` is null on
 * the first. It stays in the Thelia adapter until step 7 brings the generator to the core; the changes by hand are
 * `PageContentController`'s (core) and `ItemContentController`'s.
 *
 * Asking the generator takes the right to generate, which costs money.
 */
final readonly class ContentGenerationController
{
    private const string PAGE = '/admin/cms/pages/{id}/content';
    private const string ITEM = '/admin/cms/catalogue/{type}/{id}/content';
    private const array PAGE_REQUIREMENTS = ['id' => '\d+'];
    private const array ITEM_REQUIREMENTS = ['type' => CatalogueItemType::ROUTE_REQUIREMENT, 'id' => '\d+'];

    public function __construct(
        private FormFactoryInterface $forms,
        private AdminControllerSupport $support,
        private ContentTargetResolver $resolver,
        private ContentWriter $writer,
        private GenerationRunner $runner,
        private ContentSteps $steps,
        private ReferenceFileJudgeSetting $judgeSetting,
        private DraftNotice $notice,
        private ContentScreenActions $actions,
    ) {
    }

    #[Route(self::PAGE.'/generate', name: 'admin.cms.pages.content.generate', methods: ['POST'], requirements: self::PAGE_REQUIREMENTS)]
    #[Route(self::ITEM.'/generate', name: 'admin.cms.catalogue.content.generate', methods: ['POST'], requirements: self::ITEM_REQUIREMENTS)]
    public function generate(Request $request, int $id, ?string $type = null): Response
    {
        $target = $this->resolver->resolve($request, $id, $type);
        $this->denyUnlessMayGenerate();

        $form = $this->forms->create(BriefType::class);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->actions->backWithErrors($request, $form, $target);
        }

        $data = $form->getData();

        try {
            $reference = $this->referenceOf($data);
        } catch (ReferenceFileRefusedException $refused) {
            return $this->refuseFile($request, $refused, $target);
        }

        $brief = new Brief((string) $data['text'], self::blankToNull($data['tone'] ?? null), self::blankToNull($data['audience'] ?? null), $reference);

        return $this->run($request, $target, GenerationRequest::fromBrief($target->generationTarget(), $target->locale(), $brief));
    }

    #[Route(self::PAGE.'/revise', name: 'admin.cms.pages.content.revise', methods: ['POST'], requirements: self::PAGE_REQUIREMENTS)]
    #[Route(self::ITEM.'/revise', name: 'admin.cms.catalogue.content.revise', methods: ['POST'], requirements: self::ITEM_REQUIREMENTS)]
    public function revise(Request $request, int $id, ?string $type = null): Response
    {
        $target = $this->resolver->resolve($request, $id, $type);
        $this->denyUnlessMayGenerate();

        $form = $this->forms->create(ChangeType::class);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->actions->backWithErrors($request, $form, $target);
        }

        $current = $this->actions->documentOrFail($request, $target);

        if (!$current instanceof Document) {
            return $this->actions->back($target);
        }

        $data = $form->getData();

        try {
            $reference = $this->referenceOf($data);
        } catch (ReferenceFileRefusedException $refused) {
            return $this->refuseFile($request, $refused, $target);
        }

        return $this->run($request, $target, GenerationRequest::revision($target->generationTarget(), $target->locale(), $current, new Brief((string) $data['text'], reference: $reference)));
    }

    #[Route(self::PAGE.'/section', name: 'admin.cms.pages.content.section', methods: ['POST'], requirements: self::PAGE_REQUIREMENTS)]
    #[Route(self::ITEM.'/section', name: 'admin.cms.catalogue.content.section', methods: ['POST'], requirements: self::ITEM_REQUIREMENTS)]
    public function section(Request $request, int $id, ?string $type = null): Response
    {
        $target = $this->resolver->resolve($request, $id, $type);
        $this->denyUnlessMayGenerate();

        // The forms of the sections are named after their section, so that
        // two of them on one screen never share a field id.
        $form = $this->forms->createNamed(ContentScreen::postedSectionForm($request), ChangeType::class, null, ['section' => true]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->actions->backWithErrors($request, $form, $target);
        }

        $current = $this->actions->documentOrFail($request, $target);

        if (!$current instanceof Document) {
            return $this->actions->back($target);
        }

        $data = $form->getData();

        try {
            $reference = $this->referenceOf($data);
        } catch (ReferenceFileRefusedException $refused) {
            return $this->refuseFile($request, $refused, $target);
        }

        try {
            $generation = GenerationRequest::section($target->generationTarget(), $target->locale(), $current, (string) $data['section'], new Brief((string) $data['text'], reference: $reference));
        } catch (\InvalidArgumentException) {
            $this->support->flash($request, 'danger', $this->support->translate('This section is no longer in the page: reload the screen.'));

            return $this->actions->back($target);
        }

        return $this->run($request, $target, $generation);
    }

    /**
     * This language written from the draft of another: the generator keeps
     * the sections and writes their texts for the new reader.
     */
    #[Route(self::PAGE.'/translate', name: 'admin.cms.pages.content.translate', methods: ['POST'], requirements: self::PAGE_REQUIREMENTS)]
    #[Route(self::ITEM.'/translate', name: 'admin.cms.catalogue.content.translate', methods: ['POST'], requirements: self::ITEM_REQUIREMENTS)]
    public function writeFromAnotherLanguage(Request $request, int $id, ?string $type = null): Response
    {
        $target = $this->resolver->resolve($request, $id, $type);
        $this->denyUnlessMayGenerate();

        $sources = $target->translationSources();
        $form = $this->forms->create(TranslateType::class, null, ['sources' => array_column($sources, 'locale', 'label')]);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->actions->backWithErrors($request, $form, $target);
        }

        $sourceLocale = (string) $form->getData()['source'];
        // Read before the model writes: what the translation is later compared
        // with is the source as it was when it was read, not as it is when the
        // answer comes.
        $source = $target->translationSource($sourceLocale);

        try {
            $generation = GenerationRequest::translation($target->generationTarget(), $target->locale(), $source->document ?? new Document([]), $sourceLocale, $target->translationHeader($sourceLocale));
        } catch (\InvalidArgumentException) {
            $this->support->flash($request, 'danger', $this->support->translate('That language holds nothing to write from any more: reload the screen.'));

            return $this->actions->back($target);
        }

        return $this->run($request, $target, $generation, $source);
    }

    /**
     * The file joined to a brief or to a change, read once from its upload.
     *
     * @param array<string, mixed> $data
     *
     * @throws ReferenceFileRefusedException when the file is not one the generator takes
     */
    private function referenceOf(array $data): ?ReferenceFile
    {
        $upload = $data['reference'] ?? null;

        if (!$upload instanceof UploadedFile) {
            return null;
        }

        // Without its judge, a file would reach the model unchecked: it is
        // refused, and the editor told why, before it is even read.
        if ($this->judgeSetting->leavesTheJudgeOut()) {
            throw new ReferenceFileRefusedException(ReferenceFileRefusal::JudgeLeftOut);
        }

        return ReferenceFile::fromUpload($upload);
    }

    /**
     * A file refused before anything is called: no row of the ledger.
     */
    private function refuseFile(Request $request, ReferenceFileRefusedException $refused, ContentScreenTarget $target): Response
    {
        return $this->runner->refuse($request, $this->support->translate($refused->refusal->message()), $target->screenUrl());
    }

    private function run(Request $request, ContentScreenTarget $target, GenerationRequest $generation, ?TranslationSource $source = null): Response
    {
        // The version the screen read when the editor asked: the answer comes
        // minutes later, and replaces only the draft that was asked about.
        $read = DraftNotice::posted($request);

        // A screen already stale pays for no call.
        try {
            $target->contentTarget()->row()->claimDraft($read);
        } catch (StaleDraftException $stale) {
            return $this->runner->refuse($request, $this->notice->refused($stale), $target->screenUrl());
        }

        return $this->runner->respond(
            $request,
            $target->prepare($generation),
            function (Document $document, ?Provenance $provenance, Alongside $alongside) use ($target, $generation, $source, $read): ?HeaderOutcome {
                $content = $target->contentTarget();

                try {
                    // Refused before the current draft is kept: it is not the one replaced.
                    $content->row()->claimDraft($read);
                    // The draft the answer replaces is kept first: it can be put back.
                    $this->writer->keepDraft($content);
                    $this->steps->record($content, $generation->kind, $generation->sectionId, fn () => $this->writer->saveContent($content, $document, ProvenanceMark::encode($provenance?->toArray()), $read));
                } catch (StaleDraftException $stale) {
                    // A paid answer is not lost: kept among the previous drafts.
                    $this->writer->keepAside($content, $document, ProvenanceMark::encode($provenance?->toArray()));

                    throw GenerationException::because($this->notice->refused($stale).' '.$this->support->translate('The answer of the generator is kept among the previous drafts: put it back from there.'), $stale);
                }

                $header = $target->saveAlongside($alongside);

                if (null !== $source && null !== $generation->sourceLocale) {
                    $target->recordTranslation($generation->sourceLocale, $source);
                }

                return $header;
            },
            $target->screenUrl(),
        );
    }

    private function denyUnlessMayGenerate(): void
    {
        $this->support->denyUnless(CmsResources::GENERATE, AccessLevel::Update, 'You are not allowed to use the generator.');
    }

    private static function blankToNull(?string $value): ?string
    {
        return null === $value || '' === trim($value) ? null : trim($value);
    }
}
