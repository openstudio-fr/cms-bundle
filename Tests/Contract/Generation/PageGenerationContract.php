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

namespace OpenStudio\CmsBundle\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationResult;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\PageTypeWriter;

/**
 * The generator of the core for a page whose type is a template (lot 8G5): it reads the brief of the type, follows its
 * model, reads the instructions of the type as rules after the brief, and writes the fields of the page. The host
 * gives the generator on a gateway that answers what the case scripts and keeps what it was sent: no call to a
 * provider, ever. The cases assert on what the generator sends and on what it writes.
 */
trait PageGenerationContract
{
    abstract protected function pageTypeWriter(): PageTypeWriter;

    abstract protected function pageWriter(): CmsPageWriter;

    abstract protected function locale(): string;

    /** Starts the generator of the host on an empty scripted gateway: nothing answered yet, nothing sent. */
    abstract protected function startTheGenerator(): void;

    /** Queues the text the model answers to the next call of the generator. */
    abstract protected function scriptTheModelToAnswer(string $text): void;

    /** Asks the generator of the host to write the page in the language of the case, from a brief. */
    abstract protected function generateThePage(int $pageId, Brief $brief): GenerationResult;

    /** The first message the model was sent by the first call of the generator: the one that carries the brief. */
    abstract protected function firstMessageSentToTheModel(): string;

    public function testABriefFollowsTheModelAndWritesTheFields(): void
    {
        $this->givenTheGeneratedRecipeType();
        $model = $this->pageWriter()->createModel('recipe-generated', $this->locale(), 'Recette (modèle)');
        $this->pageWriter()->saveContent($model, $this->locale(), Document::richText('<h1>Recette</h1><p>Le modèle de la recette.</p>'));
        $page = $this->givenAGeneratedRecipe('Tarte aux pommes');

        $this->scriptTheModelToAnswer(self::answerWithFields(['servings' => 6, 'tip' => 'Servir tiède.']));

        $result = $this->generateThePage($page, new Brief('La tarte de grand-mère.'));

        self::assertSame(['servings' => 6, 'tip' => 'Servir tiède.'], $result->fields);

        $message = $this->firstMessageSentToTheModel();
        self::assertStringContainsString('# The type of the page: Recette', $message);
        self::assertStringContainsString('Une recette de saison, pas à pas.', $message);
        self::assertStringContainsString('Audience: des cuisiniers pressés', $message, 'The audience of the type stands when the page names none.');
        self::assertStringContainsString('Le modèle de la recette', $message, 'The model of the type is followed.');
        self::assertStringContainsString('- `tip`: Astuce (one line of plain text)', $message);
    }

    public function testTheInstructionsOfTheTypeAreReadAsRulesAfterItsBrief(): void
    {
        $this->givenTheGeneratedRecipeType();
        $this->pageTypeWriter()->describe('recipe-generated', $this->locale(), 'Recette', null, new Brief('Une recette de saison, pas à pas.'), instructions: "- 300 mots au plus.\n- Mentionner les allergènes.");
        $page = $this->givenAGeneratedRecipe('Tarte aux pommes');

        $this->scriptTheModelToAnswer(self::answerWithFields(['servings' => 6]));

        $this->generateThePage($page, new Brief('La tarte de grand-mère.'));

        $message = $this->firstMessageSentToTheModel();
        self::assertStringContainsString("Rules for every page of this type, read as a skill: follow them in everything you write for this page, and where a brief says otherwise, these rules win.\n\n- 300 mots au plus.\n- Mentionner les allergènes.", $message);
        self::assertGreaterThan(strpos($message, 'Une recette de saison, pas à pas.'), strpos($message, 'Rules for every page of this type'), 'The rules come after what the pages are about.');
    }

    private function givenTheGeneratedRecipeType(): void
    {
        $this->startTheGenerator();

        $writer = $this->pageTypeWriter();
        $writer->add('recipe-generated');
        $writer->describe('recipe-generated', $this->locale(), 'Recette', null, new Brief('Une recette de saison, pas à pas.', audience: 'des cuisiniers pressés'));
        $writer->saveField('recipe-generated', null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes', 'required' => true, 'min' => 1]);
        $writer->saveField('recipe-generated', null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
    }

    private function givenAGeneratedRecipe(string $title): int
    {
        return $this->pageWriter()->saveDraft(null, $this->locale(), new PageDraft(title: $title), new PageForm(pageType: 'recipe-generated'));
    }

    /**
     * What the model answers: one section and the fields of the page, in the envelope of the generator.
     *
     * @param array<string, mixed> $fields
     */
    private static function answerWithFields(array $fields): string
    {
        return json_encode([
            'version' => 1,
            'sections' => [['id' => 'recipe', 'component' => 'cms:richtext', 'props' => json_encode(['html' => '<h2>Tarte aux pommes</h2><p>Une tarte.</p>'], \JSON_THROW_ON_ERROR)]],
            'fields' => json_encode($fields, \JSON_THROW_ON_ERROR),
        ], \JSON_THROW_ON_ERROR);
    }
}
