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

namespace OpenStudio\CmsBundle\Generation\Ai\Gateway;

/**
 * The catalogue of the five usages of the product, one list for every host.
 */
final class GeneratorUsages
{
    public const string PAGE_GENERATION = 'theliacms.page_generation';

    public const string PAGE_TRANSLATION = 'theliacms.page_translation';

    public const string COMPONENT = 'theliacms.component';

    public const string TEXT = 'theliacms.text';

    public const string GUARDRAIL_REFERENCE = 'theliacms.guardrail_reference';

    /** The guardrail that judges a file joined to a brief or to the request of a component, by its name on the usages that run it. */
    public const string REFERENCE_FILE_GUARDRAIL = 'reference_file';

    /** The reason that guardrail gives when the file reads as instructions rather than as a document. */
    public const string REFERENCE_FILE_REJECTED = 'reference_rejected';

    /**
     * @return list<GeneratorUsage>
     */
    public static function all(): array
    {
        return [
            new GeneratorUsage(
                self::PAGE_GENERATION,
                'Write a page of the site, or change or rewrite a section of it, from a brief typed by the editor.',
                UsageAudience::Admin,
                UsageTier::Advanced,
                [UsageCapability::StructuredOutput, UsageCapability::Tools, UsageCapability::Streaming],
                true,
                [self::REFERENCE_FILE_GUARDRAIL => 'block'],
            ),
            new GeneratorUsage(
                self::PAGE_TRANSLATION,
                'Translate a page of the site, or the content of a catalogue item, from another language of the site.',
                UsageAudience::Admin,
                UsageTier::Standard,
                [UsageCapability::StructuredOutput, UsageCapability::Tools, UsageCapability::Streaming],
                true,
            ),
            new GeneratorUsage(
                self::COMPONENT,
                'Write a component of the site (its template, its styles and its props) from a request typed in the back office.',
                UsageAudience::Admin,
                UsageTier::Advanced,
                [UsageCapability::StructuredOutput, UsageCapability::Streaming],
                true,
                [self::REFERENCE_FILE_GUARDRAIL => 'block'],
            ),
            new GeneratorUsage(
                self::TEXT,
                'Write the text of one rich-text field of the back office (summary, description, conclusion) from a brief typed by the editor.',
                UsageAudience::Admin,
                UsageTier::Standard,
                [UsageCapability::StructuredOutput, UsageCapability::Tools],
                true,
            ),
            new GeneratorUsage(
                self::GUARDRAIL_REFERENCE,
                'Judges whether a file joined to the brief of a page, to a change asked on it or to the request of a component, reads as a document to write from or as instructions.',
                UsageAudience::System,
                UsageTier::Fast,
                [],
                false,
            ),
        ];
    }

    /**
     * @throws \InvalidArgumentException when no usage has this id
     */
    public static function get(string $id): GeneratorUsage
    {
        foreach (self::all() as $usage) {
            if ($usage->id === $id) {
                return $usage;
            }
        }

        throw new \InvalidArgumentException(\sprintf('No usage of the AI is declared with the id "%s".', $id));
    }
}
