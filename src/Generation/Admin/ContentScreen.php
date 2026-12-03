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

namespace OpenStudio\CmsBundle\Generation\Admin;

use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSteps;
use OpenStudio\CmsBundle\Content\Editing\StepView;
use OpenStudio\CmsBundle\Content\Editing\TranslationLink;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentPermission;
use OpenStudio\CmsBundle\Content\Site\SitePropRows;
use OpenStudio\CmsBundle\Documentation\DocumentationLink;
use OpenStudio\CmsBundle\Generation\Component\ComponentCandidate;
use OpenStudio\CmsBundle\Generation\Component\ComponentCandidates;
use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\HeaderOutcome;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\WebPageRead;
use OpenStudio\CmsBundle\Http\Admin\DraftNotice;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use OpenStudio\CmsBundle\Preview\PreviewLink;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The content screen: a brief and the generator on the left, the draft on
 * the right. Everything the template reads is shaped here, so the
 * controller only says which page it is about.
 */
final readonly class ContentScreen
{
    /** The query parameter that names the call the screen was reloaded after: the outcome is read from the ledger. */
    public const string OUTCOME = 'done';

    /** The query parameter that says what a translation did with the header of the page. */
    public const string HEADER = 'header';

    /** The query parameter that names the component prototyped from the screen (a row of the ledger). */
    public const string CANDIDATE = 'component';

    private const string TEMPLATE = '@TheliaCMSModule/backOffice/default-twig/content/edit.html.twig';

    /** How much of a section is quoted in the list of sections. */
    private const int EXCERPT_LENGTH = 110;

    public function __construct(
        private Environment $twig,
        private FormFactoryInterface $forms,
        private TranslatorInterface $translator,
        private AdministratorAccess $access,
        private SectionCatalog $catalog,
        private GenerationHistory $history,
        private SectionFormBuilder $sectionForms,
        private ToolkitAddresses $toolkit,
        private PreviewWidths $previewWidths,
        private SectionChoices $sectionChoices,
        private ComponentCandidates $candidates,
        private ComponentPreviewLink $componentPreviews,
        private SiteComponentPermission $componentPermission,
        private SitePropRows $propRows,
        private DocumentationLink $documentation,
        private ContentSteps $steps,
        private DraftNotice $notice,
    ) {
    }

    public function render(Request $request, ContentSubject $subject): string
    {
        $mayGenerate = $this->access->isGranted(CmsResources::GENERATE, AccessLevel::Update);
        $mayChange = $this->access->isGranted(CmsResources::PAGE, AccessLevel::Update);
        $mayPublish = $this->access->isGranted(CmsResources::PAGE_PUBLISH, AccessLevel::Update);
        $document = $subject->document;
        $lastBrief = $this->lastBrief($subject);

        return $this->twig->render(self::TEMPLATE, [
            'subject' => $subject,
            'last_brief' => $lastBrief,
            // The recall names the file the brief came with; the form does not
            // put it back, the ledger holding none of its text.
            'last_brief_reference' => null === $lastBrief ? null : $this->history->latestBriefReference($subject->target, $subject->locale),
            // The forms that ask the generator, where the host serves their route (step 7 brings them to every host).
            'brief_form' => null === $subject->offered('generate') ? null : $this->forms->create(BriefType::class, $lastBrief, ['action' => $subject->offered('generate')])->createView(),
            'change_form' => null === $subject->offered('revise') ? null : $this->forms->create(ChangeType::class, null, ['action' => $subject->offered('revise')])->createView(),
            'translate_form' => $this->translateForm($subject),
            'translation' => $this->translation($subject),
            'sections' => null === $document ? [] : $this->sections($document, $subject, $mayChange),
            'history' => array_map($this->row(...), $this->history->history($subject->target, $subject->locale, 20)),
            'outcome' => $this->outcome($request, $subject),
            'header_outcome' => $this->headerOutcome($request, $subject),
            'may_generate' => $mayGenerate,
            'may_change' => $mayChange,
            'may_publish' => $mayPublish,
            // Posted back by every form that writes the draft or publishes it.
            'draft_version' => $subject->draftVersion,
            'draft_notice' => $this->notice->banner($subject->draftAuthor, $subject->draftChangedAt),
            'toolkit_url' => $this->toolkit->url(),
            // The screen replaces the layout the link of every other screen
            // is drawn in: it carries its own, at the top of its panel.
            'help_url' => $this->documentation->forRoute((string) $request->attributes->get('_route')),
            'preview_widths' => $this->previewWidths->widths(),
            'addable' => $mayChange ? $this->sectionChoices->groups() : [],
            // Prototyping a component from the page: the right to generate
            // and the rights a component of the site takes, on a screen that
            // has the routes for it (a catalogue item has none).
            'may_prototype' => $mayGenerate && isset($subject->routes['component_generate']) && $this->componentPermission->mayMake(),
            'prototype' => $this->prototype($request, $subject),
            // The file joined to the request of a component: one field per
            // form that may be on the screen at once, the drawer and the panel.
            'prototype_reference' => [
                'request' => $this->prototypeReference(),
                'panel' => $this->prototypeReference(),
            ],
            'steps' => $mayChange && isset($subject->routes['undo']) ? $this->steps($subject) : null,
            'assets_version' => self::assetsVersion(),
        ]);
    }

    /**
     * Undo and Redo as their buttons say them: what each would play, null when
     * there is nothing to play.
     *
     * @return array{undo: string|null, redo: string|null, undo_section: string|null, redo_section: string|null}
     */
    private function steps(ContentSubject $subject): array
    {
        ['undo' => $undo, 'redo' => $redo] = $this->steps->state(new ContentKey($subject->target->type, $subject->target->id, $subject->locale));

        return [
            'undo' => null === $undo ? null : $this->translator->trans('Undo: %step%', ['%step%' => $this->stepLabel($undo)], TranslationDomain::NAME),
            'redo' => null === $redo ? null : $this->translator->trans('Redo: %step%', ['%step%' => $this->stepLabel($redo)], TranslationDomain::NAME),
            'undo_section' => $undo?->section,
            'redo_section' => $redo?->section,
        ];
    }

    private function stepLabel(StepView $step): string
    {
        $parameters = ['%section%' => (string) $step->section];
        $label = match ($step->action) {
            'apply' => $this->translator->trans('section "%section%" edited by hand', $parameters, TranslationDomain::NAME),
            'remove' => $this->translator->trans('section "%section%" removed', $parameters, TranslationDomain::NAME),
            'move' => $this->translator->trans('section "%section%" moved', $parameters, TranslationDomain::NAME),
            'duplicate' => $this->translator->trans('section "%section%" duplicated', $parameters, TranslationDomain::NAME),
            'add' => $this->translator->trans('section added', [], TranslationDomain::NAME),
            'component' => $this->translator->trans('section "%section%" added from a prototype', $parameters, TranslationDomain::NAME),
            GenerationRequest::KIND_BRIEF => $this->translator->trans('content written by the generator', [], TranslationDomain::NAME),
            GenerationRequest::KIND_REVISION => $this->translator->trans('content changed by the generator', [], TranslationDomain::NAME),
            GenerationRequest::KIND_SECTION => $this->translator->trans('section "%section%" rewritten by the generator', $parameters, TranslationDomain::NAME),
            GenerationRequest::KIND_TRANSLATION => $this->translator->trans('content translated by the generator', [], TranslationDomain::NAME),
            'restore' => $this->translator->trans('previous draft put back', [], TranslationDomain::NAME),
            default => $this->translator->trans('change of the draft', [], TranslationDomain::NAME),
        };

        return null === $step->author ? $label : $this->translator->trans('%step%, by %author%', ['%step%' => $label, '%author%' => $step->author], TranslationDomain::NAME);
    }

    /**
     * The component prototyped from this screen, when its address names a
     * candidate: what was asked, what it cost, the component with its props,
     * and the addresses of its preview, in the whole page of the theme or
     * alone, as the draft is shown. A candidate that is a change of a kept
     * component belongs to the components screen, not here.
     *
     * @return array{candidate: ComponentCandidate, existing_code: string|null, based_on_code: string|null, component: \OpenStudio\CmsBundle\Content\Site\SiteComponent|null, props: list<array<string, mixed>>, preview_url: string|null, preview_content_url: string|null, failed: bool, figures: string}|null
     */
    /**
     * The file field of a form that asks for a component, posted as
     * `reference` beside the request: the same field as on the brief.
     */
    private function prototypeReference(): FormView
    {
        return $this->forms->createNamed('reference', ReferenceFileType::class, null, [
            'help' => 'The plans and their prices, the steps of a timeline, a note: the component takes its facts and its sample texts from it. Say in the request what the component shows: the file is only read as material, and a file that gives instructions is refused. PDF, TXT or MD, up to 5 MB and 100,000 characters. The images of a PDF are not read. The file is not kept.',
        ])->createView();
    }

    private function prototype(Request $request, ContentSubject $subject): ?array
    {
        $id = $request->query->getInt(self::CANDIDATE);

        if ($id <= 0 || !isset($subject->routes['component_keep'])) {
            return null;
        }

        $candidate = $this->candidates->find($id);

        if (null === $candidate || $candidate->componentId > 0) {
            return null;
        }

        $existingCode = ComponentCandidate::siteCodeOf($candidate->existing);
        $basedOnCode = ComponentCandidate::siteCodeOf($candidate->basedOn);
        $previewUrl = null === $candidate->component ? null : $this->componentPreviews->candidate($candidate->logId, $subject->locale);

        return [
            'candidate' => $candidate,
            'component' => $candidate->component,
            'existing_code' => null !== $existingCode && null !== $this->catalog->find($candidate->existing) ? $existingCode : null,
            'based_on_code' => null !== $basedOnCode && null !== $this->catalog->find($candidate->basedOn) ? $basedOnCode : null,
            'props' => null === $candidate->component ? [] : $this->propRows->of($candidate->component),
            'preview_url' => $previewUrl,
            'preview_content_url' => null === $previewUrl ? null : $previewUrl.'?'.PreviewLink::CONTENT_ONLY.'=1',
            'failed' => GenerationHistory::STATUS_DONE !== $candidate->status,
            'figures' => $this->translator->trans('%turns% turn(s), %duration% s, %cost% USD', [
                '%turns%' => $candidate->turns,
                '%duration%' => number_format($candidate->durationMs / 1000, 1, '.', ''),
                '%cost%' => number_format($candidate->costUsd, 3, '.', ''),
            ], TranslationDomain::NAME),
        ];
    }

    /**
     * The brief the target was last written from, back in its form: a page
     * is written again from its own brief, corrected, rather than from a
     * blank.
     *
     * @return array{text: string, tone: string|null, audience: string|null}|null
     */
    private function lastBrief(ContentSubject $subject): ?array
    {
        $brief = $this->history->latestBrief($subject->target, $subject->locale);

        return null === $brief ? null : ['text' => $brief->text, 'tone' => $brief->tone, 'audience' => $brief->audience];
    }

    /**
     * The form that writes this language from another, offered when the
     * target holds nothing here and a draft elsewhere. The first language
     * in the order of the shop is picked by default.
     */
    private function translateForm(ContentSubject $subject): ?FormView
    {
        $action = $subject->offered('translate');

        if (null === $action || $subject->hasContent() || [] === $subject->translationSources) {
            return null;
        }

        return $this->forms
            ->create(TranslateType::class, ['source' => $subject->translationSources[0]['locale']], [
                'action' => $action,
                'sources' => array_column($subject->translationSources, 'locale', 'label'),
            ])
            ->createView();
    }

    /**
     * The language this one was written from, what changed in its draft
     * since, and the form that writes this language again from it when
     * something did and this one still holds a draft.
     *
     * The sections are named by their position and their words in this
     * language: the ids are the same on both sides, and this is the one the
     * editor reads. A section only the source has (added since) has no
     * position here.
     *
     * @return array{source: string, label: string, stale: bool, header: bool, changed: list<array{id: string, rank: int|null, excerpt: string}>, removed: list<array{id: string, rank: int|null, excerpt: string}>, retranslate_form: FormView|null}|null
     */
    private function translation(ContentSubject $subject): ?array
    {
        $link = $subject->translationLink;

        if (!$link instanceof TranslationLink) {
            return null;
        }

        $held = [];

        foreach ($subject->document->sections ?? [] as $index => $section) {
            $held[$section->id] = ['id' => $section->id, 'rank' => $index + 1, 'excerpt' => self::excerpt($section)];
        }

        $named = static fn (string $id): array => $held[$id] ?? ['id' => $id, 'rank' => null, 'excerpt' => ''];
        $labels = array_column($subject->translationSources, 'label', 'locale');
        $label = $labels[$link->sourceLocale] ?? $link->sourceLocale;
        $action = $subject->offered('translate');
        $retranslate = null !== $action && $link->isStale() && $subject->hasContent() && isset($labels[$link->sourceLocale]);

        return [
            'source' => $link->sourceLocale,
            'label' => $label,
            'stale' => $link->isStale(),
            'header' => $link->header,
            'changed' => array_map($named, $link->changed),
            'removed' => array_map($named, $link->removed),
            'retranslate_form' => $retranslate
                ? $this->forms->create(TranslateType::class, ['source' => $link->sourceLocale], [
                    'action' => $action,
                    'sources' => [$label => $link->sourceLocale],
                ])->createView()
                : null,
        ];
    }

    /**
     * Changes with the script and the stylesheet of the screen, so an updated
     * module is not shadowed by what the browser already holds.
     */
    private static function assetsVersion(): string
    {
        // The root of the bundle, three folders up from src/Generation/Admin/.
        $assets = \dirname(__DIR__, 3).'/templates/backOffice/default-twig/assets/';

        $times = array_map(static fn (string $file): string => (string) @filemtime($assets.$file), ['content-editor.js', 'content-editor.css', 'media-picker.js', 'image-crop.js', 'section-form.js']);

        return substr(hash('xxh3', implode('', $times)), 0, 12);
    }

    /**
     * @param bool $mayEdit whether the form to change the props by hand is offered
     *
     * @return list<array{id: string, rank: int, component: string, label: string, excerpt: string, duplicable: bool, form: FormView|null, edit: FormView|null}>
     */
    private function sections(Document $document, ContentSubject $subject, bool $mayEdit): array
    {
        $sections = [];

        foreach ($document->sections as $index => $section) {
            $definition = $this->catalog->find($section->component);

            $sections[] = [
                'id' => $section->id,
                'rank' => $index + 1,
                'component' => $section->component,
                'label' => $this->sectionChoices->label($section->component, $definition?->label() ?? $section->component),
                'excerpt' => self::excerpt($section),
                'duplicable' => $this->catalog->canBeDuplicated($section->component),
                // Changing a word by hand costs nothing: the right to change
                // the page is enough, where the generator takes its own.
                'edit' => $mayEdit && null !== $definition ? $this->sectionForms->build($definition, $section, $subject->url('update'))->createView() : null,
                'form' => null === $subject->offered('section') ? null : $this->forms
                    ->createNamed(self::sectionFormName($section->id), ChangeType::class, ['section' => $section->id], ['section' => true, 'action' => $subject->offered('section')])
                    ->createView(),
            ];
        }

        return $sections;
    }

    /**
     * The form of a section is named after it: two sections on one screen
     * never share a field id, which a label has to point at.
     */
    public static function sectionFormName(string $sectionId): string
    {
        return 'cms_change_'.preg_replace('/[^a-z0-9_]/i', '_', $sectionId);
    }

    /**
     * The name of the section form a request posted, read from its fields.
     */
    public static function postedSectionForm(Request $request): string
    {
        foreach (array_keys($request->request->all()) as $name) {
            if (\is_string($name) && str_starts_with($name, 'cms_change_')) {
                return $name;
            }
        }

        return 'cms_change_none';
    }

    /**
     * The first words a reader would recognise the section by: its title,
     * else its text, else the first text of its items.
     */
    private static function excerpt(Section $section): string
    {
        foreach (['title', 'text', 'html', 'quote', 'label', 'caption', 'alt'] as $name) {
            $value = $section->props[$name] ?? null;

            if (\is_string($value) && '' !== trim(strip_tags($value))) {
                return self::shorten($value);
            }
        }

        foreach ($section->props as $value) {
            if (\is_array($value) && \is_array($value[0] ?? null)) {
                foreach ($value[0] as $itemValue) {
                    if (\is_string($itemValue) && '' !== trim(strip_tags($itemValue))) {
                        return self::shorten($itemValue);
                    }
                }
            }
        }

        return '';
    }

    private static function shorten(string $html): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5)));

        return mb_strlen($text) > self::EXCERPT_LENGTH ? rtrim(mb_substr($text, 0, self::EXCERPT_LENGTH)).'…' : $text;
    }

    /**
     * @return array{id: int, date: \DateTimeInterface|null, kind: string, status: string, status_class: string, cost: string, duration: string, turns: int, details: string, error: string|null, pages: list<array{url: string, read: bool, error: string|null, tokens: int|null}>, left_out: list<string>}
     */
    private function row(LedgerEntry $row): array
    {
        return [
            'id' => (int) $row->id,
            'date' => $row->createdAt,
            'kind' => $this->kindLabel((string) $row->values->kind),
            'status' => $this->statusLabel((string) $row->values->status),
            'status_class' => match ($row->values->status) {
                GenerationHistory::STATUS_DONE => 'text-bg-success',
                GenerationHistory::STATUS_REFUSED, GenerationHistory::STATUS_INVALID => 'text-bg-warning',
                GenerationHistory::STATUS_RUNNING => 'text-bg-info',
                GenerationHistory::STATUS_INTERRUPTED => 'text-bg-secondary',
                default => 'text-bg-danger',
            },
            'cost' => number_format((float) $row->values->costUsd, 3, '.', ''),
            'duration' => number_format(((int) $row->values->durationMs) / 1000, 1, '.', ''),
            'turns' => (int) $row->values->turns,
            'details' => $this->detailsLabel($row),
            'error' => $row->values->error,
            'pages' => array_map(fn (WebPageRead $page): array => [
                'url' => $page->url,
                'read' => $page->wasRead(),
                'error' => null === $page->errorCode ? null : $this->readFailureLabel($page->errorCode),
                'tokens' => $page->tokens,
            ], GenerationHistory::webPagesOf($row)),
            'left_out' => GenerationHistory::leftOutOf($row),
        ];
    }

    /**
     * The outcome of the call the screen was reloaded after, read from the
     * ledger: a stream cannot leave a flash message behind, and the ledger
     * says more than a flash would.
     *
     * @return array{type: string, message: string, details: list<string>}|null
     */
    private function outcome(Request $request, ContentSubject $subject): ?array
    {
        $id = $request->query->getInt(self::OUTCOME);

        if ($id <= 0) {
            return null;
        }

        $row = $this->history->find($id, $subject->target, $subject->locale);

        if (null === $row) {
            return null;
        }

        $figures = $this->translator->trans('%turns% turn(s), %duration% s, %cost% USD', [
            '%turns%' => (int) $row->values->turns,
            '%duration%' => number_format(((int) $row->values->durationMs) / 1000, 1, '.', ''),
            '%cost%' => number_format((float) $row->values->costUsd, 3, '.', ''),
        ], TranslationDomain::NAME);

        $leftOut = GenerationHistory::leftOutOf($row);

        return match ($row->values->status) {
            GenerationHistory::STATUS_DONE => [] !== $leftOut ? [
                'type' => 'warning',
                'message' => $this->translator->trans('The draft is written (%figures%), without part of what the brief asked:', ['%figures%' => $figures], TranslationDomain::NAME),
                'details' => $leftOut,
            ] : [
                'type' => 'success',
                'message' => $this->translator->trans('The draft is written (%figures%). Read it, ask for changes, then publish it.', ['%figures%' => $figures], TranslationDomain::NAME),
                'details' => [],
            ],
            // Refused by the model, which stopped with a reason, or by a check of
            // the site before the model answered (a file joined to the brief
            // that instructs): the sentence of the ledger says which check.
            GenerationHistory::STATUS_REFUSED => null === $row->values->stopReason ? [
                'type' => 'warning',
                'message' => $this->translator->trans('A check of the site stopped this request (%figures%). Nothing was changed.', ['%figures%' => $figures], TranslationDomain::NAME),
                'details' => [(string) $row->values->error],
            ] : [
                'type' => 'warning',
                'message' => $this->translator->trans('The model declined to write this (%figures%). Reword the brief.', ['%figures%' => $figures], TranslationDomain::NAME),
                'details' => [],
            ],
            GenerationHistory::STATUS_INVALID => [
                'type' => 'warning',
                'message' => $this->translator->trans('The model answered with a document the site cannot store, twice (%figures%). Nothing was changed; try again or reword the brief.', ['%figures%' => $figures], TranslationDomain::NAME),
                'details' => [(string) $row->values->error],
            ],
            GenerationHistory::STATUS_RUNNING => [
                'type' => 'info',
                'message' => $this->translator->trans('The generation is still running (%figures%). Come back to this page in a moment.', ['%figures%' => $figures], TranslationDomain::NAME),
                'details' => [],
            ],
            GenerationHistory::STATUS_INTERRUPTED => [
                'type' => 'danger',
                'message' => $this->translator->trans('The generation was interrupted before it ended (%figures%). Nothing was changed; try again.', ['%figures%' => $figures], TranslationDomain::NAME),
                'details' => [],
            ],
            default => [
                'type' => 'danger',
                'message' => $this->translator->trans('The generation failed (%figures%). Nothing was changed.', ['%figures%' => $figures], TranslationDomain::NAME),
                'details' => [(string) $row->values->error],
            ],
        };
    }

    /**
     * What a translation did with the header of the page, read from the
     * address the screen was reloaded at: the columns it wrote, the ones it
     * left as the editor wrote them, and why an address was not derived.
     * Nothing for an item, whose header is the core's.
     *
     * @return array{type: string, message: string, details: list<string>}|null
     */
    private function headerOutcome(Request $request, ContentSubject $subject): ?array
    {
        $outcome = null === $subject->target->item ? HeaderOutcome::fromQuery((string) $request->query->get(self::HEADER)) : null;

        if (!$outcome instanceof HeaderOutcome) {
            return null;
        }

        $columns = fn (array $named): string => implode(', ', array_map(fn (string $column): string => $this->translator->trans('Header field: '.$column, [], TranslationDomain::NAME), $named));
        $written = [...$outcome->written, ...(HeaderOutcome::ADDRESS_WRITTEN === $outcome->address ? ['address'] : [])];
        $kept = [] === $outcome->kept ? null : $this->translator->trans('Kept as it was: %columns%.', ['%columns%' => $columns($outcome->kept)], TranslationDomain::NAME);
        $details = [];

        if (HeaderOutcome::ADDRESS_RESERVED === $outcome->address) {
            $details[] = $this->translator->trans('No address was derived: “%title%” is a reserved path. Set one in the settings of the page.', ['%title%' => $subject->target->title], TranslationDomain::NAME);
        }

        if ($outcome->parentNotAddressed) {
            $details[] = $this->translator->trans('The parent page has no address in this language yet: this page answers at the root until it has one.', [], TranslationDomain::NAME);
        }

        if ([] === $written) {
            // Nothing was written: what the page already held is the news.
            return null === $kept && [] === $details ? null : ['type' => 'info', 'message' => $kept ?? $details[0], 'details' => null === $kept ? \array_slice($details, 1) : $details];
        }

        return [
            'type' => 'success',
            'message' => $this->translator->trans('Header written in this language: %columns%.', ['%columns%' => $columns($written)], TranslationDomain::NAME),
            'details' => null === $kept ? $details : [$kept, ...$details],
        ];
    }

    private function kindLabel(string $kind): string
    {
        return $this->translator->trans(match ($kind) {
            GenerationRequest::KIND_BRIEF => 'Brief',
            GenerationRequest::KIND_REVISION => 'Change',
            GenerationRequest::KIND_SECTION => 'Section',
            GenerationRequest::KIND_TRANSLATION => 'Translation',
            GenerationRequest::KIND_TEXT => 'Text of a field',
            GenerationHistory::KIND_MANUAL => 'By hand',
            default => $kind,
        }, [], TranslationDomain::NAME);
    }

    /**
     * Why a web page was not read, in words: the code is for the ledger and the model.
     */
    private function readFailureLabel(string $code): string
    {
        return $this->translator->trans(match ($code) {
            'invalid_url' => 'The address is not valid',
            'url_not_allowed' => 'The address is not allowed',
            'blocked_address' => 'The address points to a private network',
            'url_not_accessible' => 'The page could not be reached',
            'unsupported_content_type' => 'This type of file cannot be read',
            'empty_page' => 'The page has no text',
            'too_many_redirects' => 'Too many redirects',
            'unreadable_pdf' => 'The PDF could not be read (damaged, protected or too large)',
            default => $code,
        }, [], TranslationDomain::NAME);
    }

    /**
     * What a call needed, on one line: "2 corrections, 1 retry, read_url ×2,
     * effort high" (the effort only when the call asked for one). Empty for a call that needed nothing of the kind.
     */
    private function detailsLabel(LedgerEntry $row): string
    {
        $parts = [];

        if ((int) $row->values->corrections > 0) {
            $parts[] = $this->translator->trans('%count% correction(s)', ['%count%' => (int) $row->values->corrections], TranslationDomain::NAME);
        }

        if ((int) $row->values->retries > 0) {
            $parts[] = $this->translator->trans('%count% retry(ies)', ['%count%' => (int) $row->values->retries], TranslationDomain::NAME);
        }

        foreach (GenerationHistory::toolsOf($row) as $name => $count) {
            $parts[] = $count > 1 ? $name.' ×'.$count : $name;
        }

        if (null !== $row->values->effort && '' !== $row->values->effort) {
            $parts[] = $this->translator->trans('effort %effort%', ['%effort%' => $row->values->effort], TranslationDomain::NAME);
        }

        return implode(', ', $parts);
    }

    private function statusLabel(string $status): string
    {
        return $this->translator->trans(match ($status) {
            GenerationHistory::STATUS_DONE => 'Written',
            GenerationHistory::STATUS_REFUSED => 'Declined',
            GenerationHistory::STATUS_INVALID => 'Refused by the site',
            GenerationHistory::STATUS_FAILED => 'Failed',
            GenerationHistory::STATUS_RUNNING => 'Running',
            GenerationHistory::STATUS_INTERRUPTED => 'Interrupted',
            default => $status,
        }, [], TranslationDomain::NAME);
    }
}
