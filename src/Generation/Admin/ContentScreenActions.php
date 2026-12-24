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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentSteps;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Editing\StaleDraftException;
use OpenStudio\CmsBundle\Content\Editing\StepOutcome;
use OpenStudio\CmsBundle\Content\InvalidDocumentException;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Http\Admin\DraftNotice;
use OpenStudio\CmsBundle\Page\Admin\MissingPageFieldsException;
use OpenStudio\CmsBundle\Page\Field\InvalidFieldsException;
use OpenStudio\CmsBundle\Page\ModelDraft;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the content screen does to the content it is given, a page or a catalogue item, without asking the generator:
 * the screen itself, every change by hand, the restore of a kept draft, Undo and Redo, the publication and the
 * withdrawal. Shared by the controllers of the pages (core), of the items and of the generator (Thelia adapter), which
 * resolve the content and hand it here.
 *
 * Every change by hand, the restore of a kept draft, the publication and the withdrawal of an item take the right to
 * change pages; every change of the draft made here is a step Undo puts back and Redo plays again (`ContentSteps`).
 */
final readonly class ContentScreenActions
{
    public function __construct(
        private AdminControllerSupport $support,
        private ContentWriter $writer,
        private ContentScreen $screen,
        private SectionUpdate $sectionUpdate,
        private TranslatorInterface $translator,
        private ContentSteps $steps,
        private DraftNotice $notice,
    ) {
    }

    public function edit(Request $request, ContentScreenTarget $target): Response
    {
        return new Response($this->screen->render($request, $target->subject()));
    }

    /**
     * A change by hand through the section form: it takes the right to
     * change pages and costs no generation.
     */
    public function byHand(Request $request, ContentScreenTarget $target, string $change, string $done): Response
    {
        $this->denyUnlessMayChange();

        $current = $this->documentOrFail($request, $target);

        if (!$current instanceof Document) {
            return $this->back($target);
        }

        $save = $this->saver($target, DraftNotice::posted($request));
        $subject = $target->subject();

        $section = 'apply' === $change ? SectionUpdate::postedSection($request) : (string) $request->request->get('section', '');

        try {
            $problems = $this->steps->record($target->contentTarget(), $change, $section, fn (): array => match ($change) {
                'apply' => $this->sectionUpdate->apply($request, $subject, $current, $save),
                'remove' => $this->sectionUpdate->remove($request, $subject, $current, $save),
                'move' => $this->sectionUpdate->move($request, $subject, $current, $save),
                'duplicate' => $this->sectionUpdate->duplicate($request, $subject, $current, $save),
                default => throw new \LogicException(\sprintf('"%s" is not a change by hand.', $change)),
            });
        } catch (StaleDraftException $stale) {
            return $this->stale($request, $target, $stale);
        }

        return $this->afterHand($request, $target, $problems, $done);
    }

    /**
     * A section added at the end of the draft: a content holding nothing yet
     * starts its draft with it.
     */
    public function add(Request $request, ContentScreenTarget $target): Response
    {
        $this->denyUnlessMayChange();

        try {
            $problems = $this->steps->record($target->contentTarget(), 'add', null, fn (): array => $this->sectionUpdate->add($request, $target->subject(), $target->draftDocument(), $this->saver($target, DraftNotice::posted($request))));
        } catch (StaleDraftException $stale) {
            return $this->stale($request, $target, $stale);
        }

        return $this->afterHand($request, $target, $problems, 'The section is added at the end of the draft, with example text: edit it by hand.');
    }

    /**
     * A kept draft put back, by whoever may change the content: the draft it
     * replaces is kept in its turn.
     */
    public function restore(Request $request, ContentScreenTarget $target): Response
    {
        $this->denyUnlessMayChange();

        try {
            $this->steps->record($target->contentTarget(), 'restore', null, fn () => $this->writer->restoreDraft($target->contentTarget(), $request->request->getInt('revision'), DraftNotice::posted($request)));
            $this->support->flash($request, 'success', $this->support->translate('The previous draft is back. The one it replaces is kept in its place.'));
        } catch (StaleDraftException $stale) {
            return $this->stale($request, $target, $stale);
        } catch (\InvalidArgumentException|InvalidDocumentException) {
            $this->support->flash($request, 'danger', $this->support->translate('This draft is no longer available.'));
        }

        return $this->back($target);
    }

    /**
     * The draft replaced by the sections of the model of the template the content follows, as one step Undo takes back;
     * the draft it replaces is kept with the previous ones. The fields left empty take the values of the model, which no
     * step takes back, like any value saved.
     *
     * @param ModelDraft|null $model null when there is nothing to start from in this language
     */
    public function startFromModel(Request $request, ContentScreenTarget $target, ?ModelDraft $model): Response
    {
        $this->denyUnlessMayChange();

        if (null === $model) {
            $this->support->flash($request, 'danger', $this->support->translate('There is no model to start from in this language: nothing was changed.'));

            return $this->back($target);
        }

        try {
            $this->steps->record($target->contentTarget(), 'model', null, fn () => $this->writer->replaceDraft($target->contentTarget(), $model->document, $model->provenance, DraftNotice::posted($request)));
            $this->fillEmptyFields($target, $model->fields);
            $this->support->flash($request, 'success', $this->support->translate('The draft holds the sections of the model.'));
        } catch (StaleDraftException $stale) {
            return $this->stale($request, $target, $stale);
        } catch (InvalidDocumentException $exception) {
            foreach ($exception->translated($this->translator) as $problem) {
                $this->support->flash($request, 'danger', $problem);
            }

            $this->support->flash($request, 'danger', $this->support->translate('The model no longer fits the sections the site offers: nothing was changed.'));
        }

        return $this->back($target);
    }

    /**
     * This language tied to the draft another one holds now, without asking
     * the generator: a translation the editor brought up to date by hand, or
     * a language written by hand from the start.
     */
    public function followTranslation(Request $request, ContentScreenTarget $target): Response
    {
        $this->denyUnlessMayChange();

        $sourceLocale = (string) $request->request->get('source');

        if (!\in_array($sourceLocale, array_column($target->translationSources(), 'locale'), true) || !$target->followTranslation($sourceLocale)) {
            $this->support->flash($request, 'danger', $this->support->translate('Both languages must hold a draft to tie one to the other.'));

            return $this->back($target);
        }

        $this->support->flash($request, 'success', $this->support->translate('This language is marked up to date with the one it was written from.'));

        return $this->back($target);
    }

    /**
     * The draft as it was before the latest change made on this screen (`$redo` false), or the change undone last,
     * played again.
     */
    public function playStep(Request $request, ContentScreenTarget $target, bool $redo): Response
    {
        $this->denyUnlessMayChange();
        $read = DraftNotice::posted($request);

        try {
            $outcome = $redo ? $this->steps->redo($target->contentTarget(), $read) : $this->steps->undo($target->contentTarget(), $read);
        } catch (StaleDraftException $stale) {
            return $this->stale($request, $target, $stale);
        } catch (InvalidDocumentException $exception) {
            foreach ($exception->translated($this->translator) as $problem) {
                $this->support->flash($request, 'danger', $problem);
            }

            $this->support->flash($request, 'danger', $this->support->translate('This change no longer fits the sections the site offers: nothing was changed.'));

            return $this->back($target);
        }

        match ($outcome) {
            StepOutcome::Done => $this->support->flash($request, 'success', $this->support->translate($redo ? 'The change is made again.' : 'The change is undone.')),
            StepOutcome::Nothing => $this->support->flash($request, 'warning', $this->support->translate($redo ? 'Nothing to redo.' : 'Nothing to undo.')),
            StepOutcome::DraftChanged => $this->support->flash($request, 'danger', $this->support->translate('The draft was changed elsewhere since (another tab, another editor, an import): nothing was changed. Reload the screen.')),
        };

        return $this->back($target);
    }

    /**
     * The fields of the template of a content. No version of the draft is read: they are kept apart from its sections.
     * What a field refuses comes back in the form, with what was typed.
     */
    public function saveFields(Request $request, FieldsScreenTarget $target): Response
    {
        $this->denyUnlessMayChange();

        $subject = $target->subject();
        $form = $this->screen->fieldsForm($subject) ?? throw new NotFoundHttpException();
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->backWithErrors($request, $form, $target);
        }

        if ($form->isValid()) {
            try {
                $target->saveFields((array) $form->getData());
                $this->support->flash($request, 'success', $this->support->translate(true === $subject->fields?->waitForPublication ? 'The fields are saved. They go online with the next publication.' : 'The fields are saved.'));

                return $this->back($target);
            } catch (InvalidFieldsException $exception) {
                foreach ($exception->translated($this->translator) as $problem) {
                    $form->addError(new FormError($problem));
                }
            }
        }

        return new Response($this->screen->render($request, $subject, $form), Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function publish(Request $request, ContentScreenTarget $target): Response
    {
        $this->support->denyUnlessMayPublish();

        try {
            $warnings = $this->writer->publish($target->contentTarget(), DraftNotice::posted($request));
        } catch (StaleDraftException $stale) {
            return $this->stale($request, $target, $stale);
        } catch (InvalidDocumentException $exception) {
            foreach ($exception->translated($this->translator) as $problem) {
                $this->support->flash($request, 'danger', $problem);
            }

            $this->support->flash($request, 'danger', $target->invalidWhenPublishing());

            return $this->back($target);
        } catch (\Throwable $refusal) {
            // Only the refusals of the family are told; any other failure goes on.
            $messages = $target->explainRefusal($refusal) ?? throw $refusal;

            foreach ($messages as $message) {
                $this->support->flash($request, 'danger', $message);
            }

            if ($refusal instanceof MissingPageFieldsException) {
                $address = $target->screenUrl();

                return new RedirectResponse($address.(str_contains($address, '?') ? '&' : '?').ContentScreen::MISSING_FIELDS.'=1');
            }

            return $this->back($target);
        }

        // In `warn` mode the content went online and its author is told what
        // to fix in it; the writer refused it in `block` mode above.
        foreach ($warnings as $warning) {
            $this->support->flash($request, 'warning', $warning);
        }

        $this->support->flash($request, 'success', $target->online());

        return $this->back($target);
    }

    /**
     * Taken offline: a catalogue item from the tab of its edit screen in the shop; a page is taken offline from its
     * settings, so it has no address for this.
     */
    public function unpublish(Request $request, ContentScreenTarget $target): Response
    {
        $this->support->denyUnlessMayPublish();

        $this->writer->unpublish($target->contentTarget());
        $this->support->flash($request, 'success', $this->support->translate('The content is offline: the draft is kept.'));

        return $this->back($target);
    }

    /**
     * What saves a document as the draft of the target, refused when the draft moved since the version read.
     *
     * @return \Closure(Document): void
     */
    public function saver(ContentScreenTarget $target, int $readVersion): \Closure
    {
        return fn (Document $document) => $this->writer->saveContent($target->contentTarget(), $document, null, $readVersion);
    }

    /**
     * A write refused because the draft moved since the screen read it: the
     * screen again, as it is now, with who changed it and when, answered 409
     * so that the script of the screen keeps what the editor typed.
     */
    public function stale(Request $request, ContentScreenTarget $target, StaleDraftException $stale): Response
    {
        $this->support->flash($request, 'danger', $this->notice->refused($stale));

        return new Response($this->screen->render($request, $target->subject()), Response::HTTP_CONFLICT);
    }

    public function documentOrFail(Request $request, ContentScreenTarget $target): ?Document
    {
        $document = $target->draftDocument();

        if (!$document instanceof Document) {
            $this->support->flash($request, 'danger', $target->nothingToChange());
        }

        return $document;
    }

    public function backWithErrors(Request $request, FormInterface $form, ContentScreenTarget $target): RedirectResponse
    {
        $this->support->flashFormErrors($request, $form);

        return $this->back($target);
    }

    public function back(ContentScreenTarget $target): RedirectResponse
    {
        return new RedirectResponse($target->screenUrl());
    }

    public function denyUnlessMayChange(): void
    {
        $this->support->denyUnless(CmsResources::PAGE, AccessLevel::Update, 'You are not allowed to change CMS pages.');
    }

    /**
     * @param array<string, int|float|string|bool|null> $values
     */
    private function fillEmptyFields(ContentScreenTarget $target, array $values): void
    {
        if (!$target instanceof FieldsScreenTarget) {
            return;
        }

        $held = $target->subject()->fields->values ?? [];
        $missing = array_filter($values, static fn (mixed $value, string $code): bool => null !== $value && null === ($held[$code] ?? null), \ARRAY_FILTER_USE_BOTH);

        if ([] !== $missing) {
            $target->saveFields($missing);
        }
    }

    /**
     * @param list<string> $problems
     */
    private function afterHand(Request $request, ContentScreenTarget $target, array $problems, string $done): RedirectResponse
    {
        if ([] === $problems) {
            $this->support->flash($request, 'success', $this->support->translate($done));
        }

        foreach ($problems as $problem) {
            $this->support->flash($request, 'danger', $problem);
        }

        return $this->back($target);
    }
}
