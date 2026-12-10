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
use OpenStudio\CmsBundle\Content\InvalidDocumentException;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionAppearance;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\Thread\ChangedSections;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A section changed or removed by hand: the form of its props read back into
 * the document, or the section taken out of it, stored through the writer
 * like a generated document, and written to the ledger as a manual change so
 * the next request starts from it.
 */
final readonly class SectionUpdate
{
    public function __construct(
        private SectionFormBuilder $forms,
        private SectionCatalog $catalog,
        private GenerationHistory $history,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \Closure(Document): void $save stores the document; throws InvalidDocumentException when the site refuses it
     *
     * @return list<string> the problems, empty when the section was saved
     */
    public function apply(Request $request, ContentSubject $subject, Document $current, \Closure $save): array
    {
        $sectionId = self::postedSection($request);
        $section = null === $sectionId ? null : $current->section($sectionId);

        if (null === $section) {
            return [$this->translator->trans('This section is no longer in the document: reload the screen.', [], TranslationDomain::NAME)];
        }

        $definition = $this->catalog->find($section->component);

        if (null === $definition) {
            return [$this->translator->trans('This section uses a component the site no longer has.', [], TranslationDomain::NAME)];
        }

        $form = $this->forms->build($definition, $section, $subject->url('update'));
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return [$this->translator->trans('Nothing was sent.', [], TranslationDomain::NAME)];
        }

        if (!$form->isValid()) {
            $problems = [];

            foreach ($form->getErrors(true) as $error) {
                $problems[] = (string) $error->getMessage();
            }

            return $problems ?: [$this->translator->trans('The form could not be read.', [], TranslationDomain::NAME)];
        }

        try {
            $appearance = SectionAppearance::fromArray(SectionFormBuilder::appearanceFrom($form));
        } catch (InvalidDocumentException $exception) {
            return $exception->translated($this->translator);
        }

        try {
            // Normalised here, so that the ledger keeps what the draft keeps
            // (a h1 typed in a free text is a h2 in both).
            $document = $current->withSection($section
                ->withProps($definition->normalizeProps($this->forms->propsFrom((array) $form->getData(), $definition->schema()->props, $section->props)))
                ->withAppearance($appearance));

            $save($document);
        } catch (InvalidDocumentException $exception) {
            return $exception->translated($this->translator);
        }

        $this->history->recordManual($subject->target, $subject->locale, $document->toJson(), \sprintf('Section "%s" edited by hand.', $section->id), ChangedSections::between($current, $document));

        return [];
    }

    /**
     * A section taken out of the document, the others kept in their order.
     *
     * @param \Closure(Document): void $save
     *
     * @return list<string> the problems, empty when the section was removed
     */
    public function remove(Request $request, ContentSubject $subject, Document $current, \Closure $save): array
    {
        $sectionId = (string) $request->request->get('section', '');
        $section = '' === $sectionId ? null : $current->section($sectionId);

        if (null === $section) {
            return [$this->translator->trans('This section is no longer in the document: reload the screen.', [], TranslationDomain::NAME)];
        }

        $document = $current->withoutSection($section->id);

        try {
            $save($document);
        } catch (InvalidDocumentException $exception) {
            return $exception->translated($this->translator);
        }

        $this->history->recordManual($subject->target, $subject->locale, $document->toJson(), \sprintf('Section "%s" removed by hand.', $section->id), ChangedSections::between($current, $document));

        return [];
    }

    /**
     * A section moved by hand: one place up or down (`direction`), or
     * dropped at a rank counted from 0 (`position`).
     *
     * @return list<string> what went wrong, empty when the draft is saved
     */
    public function move(Request $request, ContentSubject $subject, Document $current, \Closure $save): array
    {
        $sectionId = (string) $request->request->get('section', '');
        $section = '' === $sectionId ? null : $current->section($sectionId);
        $direction = (string) $request->request->get('direction', '');
        $position = $request->request->get('position');
        $dropped = \is_string($position) && ctype_digit($position);

        if (null === $section || (!$dropped && !\in_array($direction, ['up', 'down'], true))) {
            return [$this->translator->trans('This section is no longer in the document: reload the screen.', [], TranslationDomain::NAME)];
        }

        $document = $dropped
            ? $current->withSectionAt($section->id, (int) $position)
            : $current->withSectionMoved($section->id, 'up' === $direction ? -1 : 1);

        if ($document === $current) {
            return [];
        }

        try {
            $save($document);
        } catch (InvalidDocumentException $exception) {
            return $exception->translated($this->translator);
        }

        $this->history->recordManual($subject->target, $subject->locale, $document->toJson(), $dropped
            ? \sprintf('Section "%s" moved to rank %d by hand.', $section->id, (int) $position + 1)
            : \sprintf('Section "%s" moved %s by hand.', $section->id, $direction), ChangedSections::between($current, $document));

        return [];
    }

    /**
     * A component of the catalogue added by hand at the end of the draft,
     * filled with its sample props: the section shows at once in the preview,
     * and its text is then edited like any other. A page holding nothing yet
     * starts its draft with it. Only a component the site offers is added.
     *
     * @param \Closure(Document): void $save
     *
     * @return list<string> what went wrong, empty when the draft is saved
     */
    public function add(Request $request, ContentSubject $subject, ?Document $current, \Closure $save): array
    {
        return $this->addComponent((string) $request->request->get('component', ''), $subject, $current, $save);
    }

    /**
     * The same, for a component named: with the props typed in the controls of
     * its page (already normalised by the component) instead of its sample.
     *
     * @param \Closure(Document): void  $save
     * @param array<string, mixed>|null $props null for the sample of the component
     *
     * @return list<string> what went wrong, empty when the draft is saved
     */
    public function addComponent(string $name, ContentSubject $subject, ?Document $current, \Closure $save, ?array $props = null): array
    {
        $definition = $this->catalog->offered()[$name] ?? null;

        if (null === $definition) {
            return [$this->translator->trans('This component is not offered on this site: reload the screen.', [], TranslationDomain::NAME)];
        }

        $current ??= new Document([]);

        try {
            $section = new Section($current->freeSectionId($name), $name, $props ?? $definition->normalizeProps($definition->sample()));
            $document = $current->withSectionAppended($section);
            $save($document);
        } catch (InvalidDocumentException $exception) {
            return $exception->translated($this->translator);
        }

        $this->history->recordManual($subject->target, $subject->locale, $document->toJson(), \sprintf('Section "%s" added by hand (%s).', $section->id, $name), ChangedSections::between($current, $document));

        return [];
    }

    /**
     * A section duplicated by hand: the same component, props and
     * appearance under an id no other section holds, put right after the
     * original. Only the draft of the language edited changes. A section of
     * a component the site put away is not copied, as it would not be added.
     *
     * @return list<string> what went wrong, empty when the draft is saved
     */
    public function duplicate(Request $request, ContentSubject $subject, Document $current, \Closure $save): array
    {
        $sectionId = (string) $request->request->get('section', '');
        $section = '' === $sectionId ? null : $current->section($sectionId);

        if (null === $section) {
            return [$this->translator->trans('This section is no longer in the document: reload the screen.', [], TranslationDomain::NAME)];
        }

        if (!$this->catalog->canBeDuplicated($section->component)) {
            return [$this->translator->trans('This component is not offered on this site: reload the screen.', [], TranslationDomain::NAME)];
        }

        $copy = new Section($current->freeSectionId($section->component), $section->component, $section->props, $section->appearance);
        $document = $current->withSectionAfter($section->id, $copy);

        try {
            $save($document);
        } catch (InvalidDocumentException $exception) {
            return $exception->translated($this->translator);
        }

        $this->history->recordManual($subject->target, $subject->locale, $document->toJson(), \sprintf('Section "%s" duplicated by hand as "%s".', $section->id, $copy->id), ChangedSections::between($current, $document));

        return [];
    }

    public static function postedSection(Request $request): ?string
    {
        foreach ($request->request->all() as $name => $fields) {
            if (\is_string($name) && str_starts_with($name, SectionFormBuilder::PREFIX) && \is_array($fields) && \is_string($fields['section'] ?? null)) {
                return $fields['section'];
            }
        }

        return null;
    }
}
