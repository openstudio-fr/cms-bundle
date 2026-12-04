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

namespace OpenStudio\CmsBundle\Generation\Text\Admin;

use OpenStudio\CmsBundle\Generation\GeneratorAvailability;
use OpenStudio\CmsBundle\Generation\Text\TextField;
use OpenStudio\CmsBundle\Generation\Text\TextGenerator;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The button that writes a rich-text field from a brief, on the screens whose fields it serves: the configuration the
 * script reads and the script, drawn where the rich-text editor of the screen is (`location`), or nothing.
 *
 * Each screen gets the fields the button sits beside, what each of them is for, and where the form keeps the title,
 * the id and the language of the object. The CMS page form keeps no id nor language: they are the ones of the screen.
 * Nothing is drawn without the right to generate, nor where the generator of texts cannot serve (the button would only
 * get its refusal). Thelia draws it from the hook `wysiwyg.js` (`TextBriefHook`), a Symfony host from the relay
 * `@CmsAdmin/_editor_scripts` (`cms_text_brief()`), where only the screen of a page calls it.
 */
final readonly class TextBriefScripts
{
    /** The location of the settings screen of a CMS page. */
    public const string PAGE_LOCATION = 'cms-page-edit-js';

    /**
     * By location: the type of the object, the name of its form, and its fields by name. Beside the page, the screens
     * of the catalogue of a shop, whose forms the Thelia back office names.
     *
     * @var array<string, array{type: string, form: string, fields: array<string, TextField>}>
     */
    private const array SCREENS = [
        self::PAGE_LOCATION => ['type' => 'page', 'form' => 'cms_page', 'fields' => ['chapo' => TextField::Summary, 'description' => TextField::Description]],
        'product-edit-js' => ['type' => 'product', 'form' => 'thelia_product_modification', 'fields' => self::CATALOGUE_FIELDS],
        'category-edit-js' => ['type' => 'category', 'form' => 'thelia_category_modification', 'fields' => self::CATALOGUE_FIELDS],
        'wysiwyg-brand-edit-js' => ['type' => 'brand', 'form' => 'thelia_brand_modification', 'fields' => self::CATALOGUE_FIELDS],
        'folder-edit-js' => ['type' => 'folder', 'form' => 'thelia_folder_modification', 'fields' => self::CATALOGUE_FIELDS],
        'content-edit-js' => ['type' => 'content', 'form' => 'thelia_content_modification', 'fields' => self::CATALOGUE_FIELDS],
    ];

    private const array CATALOGUE_FIELDS = ['chapo' => TextField::Summary, 'description' => TextField::Description, 'postscriptum' => TextField::Conclusion];

    private const string SCRIPT = __DIR__.'/../../../../templates/backOffice/default-twig/assets/rich-text-brief.js';

    public function __construct(
        private AdministratorAccess $access,
        private UrlGeneratorInterface $urls,
        private Languages $languages,
        private Environment $twig,
        private GeneratorAvailability $availability,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * The configuration and the script of the button on the screen of this location, or an empty string.
     *
     * @param Request|null $request the main request, whose page and language the settings screen of a page edits
     */
    public function render(string $location, ?Request $request): string
    {
        $screen = self::SCREENS[$location] ?? null;

        if (null === $screen || !$this->access->isGranted(CmsResources::GENERATE, AccessLevel::Update)) {
            return '';
        }

        if (!$this->availability->isAvailable(TextGenerator::USAGE)) {
            return '';
        }

        return $this->twig->render('@TheliaCMSModule/backOffice/default-twig/text-brief/_hook.html.twig', [
            'config' => $this->config($screen, $request),
            'assets_version' => substr(hash('xxh3', (string) @filemtime(self::SCRIPT)), 0, 12),
        ]);
    }

    /**
     * @param array{type: string, form: string, fields: array<string, TextField>} $screen
     *
     * @return array<string, mixed>
     */
    private function config(array $screen, ?Request $request): array
    {
        $form = $screen['form'];
        $config = [
            'url' => $this->urls->generate('admin.cms.text.generate'),
            'outcomeUrl' => $this->urls->generate('admin.cms.text.outcome'),
            'type' => $screen['type'],
            'title' => $form.'[title]',
            'idField' => $form.'[id]',
            'localeField' => $form.'[locale]',
            'fields' => array_map(
                static fn (string $name, TextField $field): array => ['name' => $form.'['.$name.']', 'kind' => $field->value],
                array_keys($screen['fields']),
                array_values($screen['fields']),
            ),
            'messages' => $this->messages(),
        ];

        if ('page' === $screen['type']) {
            $config['id'] = (int) $request?->attributes->get('id', 0);
            $config['locale'] = null === $request ? null : $this->languages->edited($request)->locale;
            $config['idField'] = null;
            $config['localeField'] = null;
        }

        return $config;
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        $messages = [
            'button' => 'Write from a brief',
            'title' => 'Write this text from a brief',
            'brief' => 'What the text should say',
            'briefHelp' => 'The facts to give, the tone, the length. The generator reads what the field holds, the title, and may search the catalogue and the pages of the site.',
            'tone' => 'Tone',
            'audience' => 'Audience',
            'write' => 'Write',
            'writing' => 'Writing…',
            'again' => 'Write again',
            'replace' => 'Replace the text',
            'insert' => 'Insert at the cursor',
            'cancel' => 'Cancel',
            'preview' => 'The text written, not saved yet',
            'cost' => 'Cost: %cost% $',
            'failed' => 'The text could not be written.',
            'cut' => 'The connection was cut before the answer: the text may have been written all the same. Looking for it…',
            'lost' => 'No text came back for this brief. Write it again if you still need it.',
            'noEditor' => 'The editor of this field cannot be reached: the text cannot be put in it.',
        ];

        return array_map(fn (string $message): string => $this->translator->trans($message, [], TranslationDomain::NAME), $messages);
    }
}
