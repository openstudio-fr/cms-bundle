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

namespace OpenStudio\CmsBundle;

use OpenStudio\CmsBundle\Generation\PageGeneration;
use OpenStudio\CmsBundle\Generation\PageGenerator;
use OpenStudio\CmsBundle\ImportExport\Archive\ArchiveLimits;
use OpenStudio\CmsBundle\Showcase\ShowcaseServices;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The services of the core, for any host: the Thelia module loads them from its own
 * configureServices(), a Symfony application from its kernel, followed by SymfonyServices. The core
 * names no class of a host.
 */
final class CoreServices
{
    public static function configure(ServicesConfigurator $services): void
    {
        $services->load(__NAMESPACE__.'\\', __DIR__)
            ->exclude([
                __FILE__,
                // The Symfony adapter: a Symfony application loads it with SymfonyServices.
                __DIR__.'/Symfony',
                // The bundle class of a Symfony host, not a service (it registers them).
                __DIR__.'/OpenStudioCmsBundle.php',
                // Implements the interfaces of the component showcase, a suggestion: registered below, only where it is installed.
                __DIR__.'/Showcase',
                // The port of the AI: value objects, enums, a catalogue and interfaces, built by hand or given by a host.
                __DIR__.'/Generation/Ai/Gateway',
                // The thread of a page: value objects read from the ledger.
                __DIR__.'/Generation/Thread',
                // Value objects, exceptions and results: built by the code that uses them,
                // never wired by the container.
                __DIR__.'/Evaluation/Run.php',
                __DIR__.'/Evaluation/BriefReport.php',
                __DIR__.'/Content/Pipeline/StimulusAttributeSanitizer.php',
                __DIR__.'/Http/ContentSecurityPolicy.php',
                __DIR__.'/Content/Editing/ContentKey.php',
                __DIR__.'/Content/Editing/ContentSnapshot.php',
                __DIR__.'/Content/Editing/Revision.php',
                __DIR__.'/Content/Editing/TranslationLink.php',
                __DIR__.'/Generation/TranslationBackfillOutcome.php',
                __DIR__.'/Content/Kind/KindContentDeletionRefusedException.php',
                __DIR__.'/Content/PropType.php',
                __DIR__.'/Content/EmbedPlatform.php',
                __DIR__.'/Content/EmbedAddress.php',
                __DIR__.'/Address/AddressForm.php',
                __DIR__.'/Address/AddressHolder.php',
                __DIR__.'/Address/AddressTakenException.php',
                __DIR__.'/Address/ResolvedAddress.php',
                __DIR__.'/Maintenance/PurgeReport.php',
                __DIR__.'/Content/Site/SiteComponent.php',
                __DIR__.'/Content/Site/InvalidSiteComponentException.php',
                __DIR__.'/Generation/Brief.php',
                // Built by the code that reads a ledger or a screen, around values it holds.
                __DIR__.'/Generation/GenerationTarget.php',
                __DIR__.'/Generation/GenerationRequest.php',
                __DIR__.'/Generation/Admin/ContentSubject.php',
                __DIR__.'/Catalogue/CatalogueItem.php',
                __DIR__.'/Generation/ReferenceFile.php',
                __DIR__.'/Generation/ReferenceFileRefusedException.php',
                __DIR__.'/Generation/Component/ComponentRequest.php',
                __DIR__.'/Generation/Component/SampleMediaItem.php',
                __DIR__.'/Generation/Component/SampleRecord.php',
                __DIR__.'/Generation/DocumentProblem.php',
                __DIR__.'/Skill/Skill.php',
                __DIR__.'/Media/Video/ProcessOutcome.php',
                __DIR__.'/Page/Document/PageDocument.php',
                __DIR__.'/Page/Document/PageDocumentText.php',
                __DIR__.'/Page/Document/StoredPageDocument.php',
                __DIR__.'/Storage/StoredTime.php',
                __DIR__.'/Media/Video/VideoConversion.php',
                __DIR__.'/Media/Video/RunVideoConversion.php',
                __DIR__.'/Generation/Ledger/LedgerValues.php',
                __DIR__.'/Generation/Ledger/LedgerProgress.php',
                __DIR__.'/Generation/Ledger/LedgerEntry.php',
                __DIR__.'/Generation/Ledger/LedgerColumns.php',
                __DIR__.'/Menu/Admin/MenuItemData.php',
                __DIR__.'/Menu/Admin/MenuItemRow.php',
                __DIR__.'/Menu/Storage/StoredMenu.php',
                __DIR__.'/Menu/Storage/StoredMenuEntry.php',
                __DIR__.'/Menu/Storage/MenuEntryValues.php',
                __DIR__.'/Menu/Storage/MenuLocaleTakenException.php',
                __DIR__.'/Script/Storage/StoredScript.php',
                __DIR__.'/Script/Storage/ScriptValues.php',
                __DIR__.'/Content/Site/Storage/StoredComponent.php',
                __DIR__.'/Content/Site/Storage/ComponentValues.php',
                __DIR__.'/Content/Site/Storage/ComponentCodeTakenException.php',
                __DIR__.'/Skill/Storage/StoredSkill.php',
                __DIR__.'/Skill/Storage/SkillValues.php',
                __DIR__.'/Skill/Storage/SkillCodeTakenException.php',
                __DIR__.'/Form/Storage/StoredForm.php',
                __DIR__.'/Form/Storage/StoredFormField.php',
                __DIR__.'/Form/Storage/FormValues.php',
                __DIR__.'/Form/Storage/FieldValues.php',
                __DIR__.'/Form/Storage/FormTexts.php',
                __DIR__.'/Form/Storage/FieldTexts.php',
                __DIR__.'/Form/Storage/FormCodeTakenException.php',
                __DIR__.'/Form/Storage/FieldNameTakenException.php',
                __DIR__.'/Form/Storage/StoredSubmission.php',
                __DIR__.'/Form/Storage/SubmissionValues.php',
                __DIR__.'/Form/Storage/SubmissionCriteria.php',
                __DIR__.'/Page/Document/PageDocumentLink.php',
                __DIR__.'/Page/Admin/PageDocumentRow.php',
                __DIR__.'/Page/PageCard.php',
                __DIR__.'/Page/PageImage.php',
                __DIR__.'/Page/PageTagName.php',
                __DIR__.'/Page/PageTemplate.php',
                __DIR__.'/Page/PageTypeCode.php',
                __DIR__.'/Page/PublishedPage.php',
                __DIR__.'/Page/Head/PageHead.php',
                __DIR__.'/Page/Head/PageHeadAlternate.php',
                __DIR__.'/Page/Head/PageHeadCrumb.php',
                __DIR__.'/Partial/Catalogue/PickableItem.php',
                __DIR__.'/Partial/PartialProp.php',
                __DIR__.'/Settings/ElementStyle.php',
                __DIR__.'/Settings/SiteTypography.php',
                __DIR__.'/Settings/Style/StyleChoices.php',
                __DIR__.'/Settings/Style/StyleKind.php',
                __DIR__.'/Settings/Style/ThemeSetting.php',
                __DIR__.'/Settings/SenderRateLimit.php',
                // Built by LinkedPagesFinder for the drawer of the pages of an element.
                __DIR__.'/Page/Admin/LinkedPage.php',
                __DIR__.'/Page/Admin/LinkedPages.php',
                // The file received by an upload, built by the controller that takes it.
                __DIR__.'/Page/Document/PageDocumentUpload.php',
                // Value objects and exceptions of the content: built by the code that reads a document,
                // never wired by the container (the Thelia module excluded them from its own load).
                __DIR__.'/Content/Section.php',
                __DIR__.'/Content/Prop.php',
                __DIR__.'/Content/PropLabel.php',
                __DIR__.'/Content/PropSchema.php',
                __DIR__.'/Content/InvalidDocumentException.php',
                __DIR__.'/Content/UnknownSectionException.php',
                // Value objects and results of the content and of the generation, built by the code that uses them (they
                // were excluded from the load of the Thelia module):
                __DIR__.'/Content/Document.php',
                // Built per call by PageContentTargets, around the page they serve.
                __DIR__.'/Page/Admin/PageContentTarget.php',
                __DIR__.'/Page/Admin/PageContentRow.php',
                __DIR__.'/Page/Admin/KindContentTarget.php',
                __DIR__.'/Content/Editing/RestorableDraft.php',
                __DIR__.'/Content/Editing/TranslationSource.php',
                __DIR__.'/Content/Partial/PartialSection.php',
                __DIR__.'/Content/Theme/ThemeComponentSection.php',
                __DIR__.'/Content/Theme/ThemeSections.php',
                __DIR__.'/Content/Site/SiteComponentSection.php',
                __DIR__.'/Generation/PageHeader.php',
                __DIR__.'/Generation/HeaderOutcome.php',
                __DIR__.'/Generation/Alongside.php',
                // What a call to a generator hands back and the request of a text, built by the code that uses them.
                __DIR__.'/Generation/GenerationResult.php',
                __DIR__.'/Generation/Usage.php',
                __DIR__.'/Generation/Text/TextRequest.php',
                __DIR__.'/Generation/Text/TextResult.php',
                // Built per request by the resolver of the content screen, around the page it serves.
                __DIR__.'/Generation/Admin/PageScreenTarget.php',
                // Built by ComponentCandidates from a row of the ledger.
                __DIR__.'/Generation/Component/ComponentCandidate.php',
                // What the generator of components hands back, built by it.
                __DIR__.'/Generation/Component/ComponentResult.php',
                // The verdict of the judge of joined files, an enum.
                __DIR__.'/Generation/Guardrail/ReferenceFileVerdict.php',
                // The gateway that runs the judge of joined files before the call: a host whose AI layer runs no
                // guardrail of the product wires it around its own (SymfonyServices); Thelia's layer runs the judge.
                __DIR__.'/Generation/Guardrail/JudgedGateway.php',
                // Built by a run of an import around the archive it reads; the ceilings are defined below.
                __DIR__.'/ImportExport/Archive/ArchiveLimits.php',
                __DIR__.'/ImportExport/Archive/SiteArchive.php',
                __DIR__.'/ImportExport/Archive/SiteExport.php',
                __DIR__.'/ImportExport/Archive/ReceivedFiles.php',
                __DIR__.'/ImportExport/Admin/TransferStage.php',
                __DIR__.'/ImportExport/Admin/WaitingTransfer.php',
                __DIR__.'/ImportExport/MediaEntry.php',
                __DIR__.'/ImportExport/DocumentEntry.php',
                // Wired by hand in TheliaCMS::configureServices(), only when ux-icons is installed: it
                // implements one of its interfaces and joins its chain of registries by a tag.
                __DIR__.'/Media/Icon/CmsIconRegistry.php',
            ])
            ->autowire(true)
            ->autoconfigure(true);

        // The generator of the pages the runner of a generation calls.
        $services->alias(PageGeneration::class, PageGenerator::class);

        // The ceilings of an archive received, from the parameters of the site.
        $services->set(ArchiveLimits::class)
            ->factory([ArchiveLimits::class, 'fromParameters'])
            ->args([new Reference('parameter_bag')]);

        ShowcaseServices::configure($services);
    }
}
