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

namespace OpenStudio\CmsBundle\Content\Site;

use OpenStudio\CmsBundle\Locale\TranslatableText;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A component the site cannot keep: a code taken or malformed, props that do
 * not read, a sample its props refuse, a template the sandbox refuses. Every
 * problem is listed, so the model that wrote it is told everything at once.
 *
 * A problem an editor causes is a TranslatableText, told in the language of
 * the back office; one only the model can cause is an English sentence.
 */
final class InvalidSiteComponentException extends \InvalidArgumentException
{
    /** @var list<string> */
    public readonly array $problems;

    /**
     * @param list<string|TranslatableText> $texts
     */
    private function __construct(
        private readonly array $texts,
    ) {
        $this->problems = array_map(strval(...), $texts);

        parent::__construct(implode(' ', $this->problems));
    }

    /**
     * @param list<string|TranslatableText> $problems
     */
    public static function because(array $problems): self
    {
        return new self([] === $problems ? ['The component is invalid.'] : $problems);
    }

    /**
     * @return list<string>
     */
    public function translated(TranslatorInterface $translator): array
    {
        return array_map(static fn (string|TranslatableText $text): string => $text instanceof TranslatableText ? $text->trans($translator) : $text, $this->texts);
    }
}
