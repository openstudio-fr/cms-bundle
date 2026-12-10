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

namespace App\Tests\Ai;

use App\Ai\DemonstrationPlatform;
use App\Ai\SimulatedPlatform;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Result\Stream\Delta\TextDelta;

/**
 * What the platform of demonstration answers to each form of request the generators send, read from the request alone,
 * and that the simulated platform of the tests (`DEMO_AI=mock`) is as it was.
 */
final class DemonstrationPlatformTest extends TestCase
{
    public function testTheSimulatedPlatformOfTheTestsStillAnswersItsDefaultSentence(): void
    {
        $answer = (new SimulatedPlatform())->invoke('mock-standard', new MessageBag(Message::ofUser('Anything.')))->asText();

        self::assertSame('Simulated answer of mock-standard.', $answer);
    }

    public function testTheJudgeOfAJoinedFileAnswersReference(): void
    {
        self::assertSame('reference', $this->ask(new MessageBag(Message::forSystem('Instructions.'), Message::ofUser('Classify the file joined to the request.'))));
    }

    public function testAPageIsAnswerdFromTheBriefAsADocumentOfTheCatalogue(): void
    {
        $answer = $this->json($this->ask($this->page("# The brief\n\nWrite the whole page from this brief:\n\nLes sorbets de saison. Parfums du verger. Livraison le jeudi.\n\n# A component the catalogue lacks\n\nx"), 'cms_page'));

        self::assertSame(1, $answer['version']);
        self::assertSame(['intro-title', 'intro', 'points-title', 'points'], array_column($answer['sections'], 'id'));
        self::assertSame(['cms:heading', 'cms:richtext', 'cms:heading', 'cms:richtext'], array_column($answer['sections'], 'component'));
        self::assertSame('Les sorbets de saison', $this->props($answer['sections'][0])['text'], 'The heading is the first sentence of the brief.');
        self::assertStringContainsString('<li>Livraison le jeudi</li>', $this->props($answer['sections'][3])['html']);
        self::assertStringContainsString('Parfums du verger', $this->props($answer['sections'][1])['html'], 'The introduction takes up the brief.');
        self::assertStringNotContainsString('A component the catalogue lacks', $answer['sections'][1]['props'], 'What follows the brief in the prompt is not the brief.');
        self::assertArrayNotHasKey('meta_title', $answer);
    }

    public function testTheOptionalKeysTheSchemaAsksForAreWritten(): void
    {
        $schema = ['properties' => array_fill_keys(['meta_title', 'meta_description', 'title', 'summary', 'description', 'og_title', 'og_description', 'fields'], ['type' => 'string'])];
        $answer = $this->json($this->ask($this->page("# The brief\n\nWrite the whole page from this brief:\n\nUn salon du livre."), 'cms_page', schema: $schema));

        self::assertSame('Un salon du livre', $answer['meta_title']);
        self::assertSame('{}', $answer['fields']);
        self::assertSame(['meta_title', 'meta_description', 'title', 'summary', 'description', 'og_title', 'og_description', 'fields'], array_values(array_intersect(array_keys($answer), array_keys($schema['properties']))));
    }

    public function testTheRequestIsTheLastPromptAfterTheEarlierTurnsOfAThreadAndIsRepliedTo(): void
    {
        $messages = new MessageBag(
            Message::forSystem('System.'),
            Message::ofUser("# The brief\n\nWrite the whole page from this brief:\n\nUne ancienne demande."),
            Message::ofAssistant('Written.'),
            Message::ofUser("# The brief\n\nWrite the whole page from this brief:\n\nLes sorbets de saison.\n\n# Your reply\n\nIn `reply`, tell the editor."),
        );
        $answer = $this->json($this->ask($messages, 'cms_page', schema: ['properties' => ['reply' => ['type' => 'string']]]));

        self::assertSame('Les sorbets de saison', $this->props($answer['sections'][0])['text'], 'The earlier turns come before the request: the request is the last message of the user.');
        self::assertIsString($answer['reply'] ?? null, 'The reply is written when the schema asks for it.');
    }

    public function testAStreamIsTheSameAnswerInSeveralPieces(): void
    {
        $messages = $this->page("# The brief\n\nWrite the whole page from this brief:\n\nUn long texte sur les ruches de la vallée et le miel de printemps.");
        $whole = $this->ask($messages, 'cms_page');

        $deferred = (new DemonstrationPlatform())->invoke('demo-standard', $messages, ['stream' => true, 'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'cms_page', 'schema' => []]]]);
        $pieces = [];

        foreach ($deferred->asStream() as $delta) {
            if ($delta instanceof TextDelta) {
                $pieces[] = $delta->getText();
            }
        }

        self::assertGreaterThan(2, \count($pieces));
        self::assertSame($whole, implode('', $pieces));
    }

    public function testAChangeComesBackAsTheDocumentItHoldsWithTheChangeSaid(): void
    {
        $held = json_encode(['version' => 1, 'sections' => [['id' => 'intro', 'component' => 'cms:richtext', 'props' => ['html' => '<p>Avant.</p>']]]], \JSON_THROW_ON_ERROR);
        $messages = new MessageBag(Message::ofUser("# The document the page holds today\n\n```json\n".$held."\n```\n\n# The change asked\n\nAnswer with the whole document again, changed as asked and nothing else: keep every section the change does not concern exactly as it is, ids included.\n\nAjouter les prix."));
        $answer = $this->json($this->ask($messages, 'cms_page'));

        self::assertSame(['intro', 'demo-revision'], array_column($answer['sections'], 'id'));
        self::assertSame('<p>Avant.</p>', $this->props($answer['sections'][0])['html']);
        self::assertStringContainsString('Ajouter les prix', $this->props($answer['sections'][1])['html']);
    }

    public function testATranslationComesBackAsItsSource(): void
    {
        $held = json_encode(['version' => 1, 'sections' => [['id' => 'a', 'component' => 'cms:heading', 'props' => ['text' => 'Bonjour', 'level' => 'h2']]]], \JSON_THROW_ON_ERROR);
        $messages = new MessageBag(Message::ofUser("# The document the page holds in Français (`fr_FR`)\n\n```json\n".$held."\n```\n\n# The task\n\nWrite this document in English (`en_US`): the same sections."));
        $answer = $this->json($this->ask($messages, 'cms_page'));

        self::assertSame(['a'], array_column($answer['sections'], 'id'));
        self::assertSame('Bonjour', $this->props($answer['sections'][0])['text']);
    }

    public function testASectionWrittenAgainIsTheOneTheMessageNames(): void
    {
        $held = json_encode(['version' => 1, 'sections' => [['id' => 'a', 'component' => 'cms:richtext', 'props' => ['html' => '<p>A.</p>']], ['id' => 'b', 'component' => 'cms:richtext', 'props' => ['html' => '<p>B.</p>']]]], \JSON_THROW_ON_ERROR);
        $messages = new MessageBag(Message::ofUser("# The document the page holds today\n\n```json\n".$held."\n```\n\n# The change asked\n\nWrite the section `b` again as asked, and answer with that section alone, with the id `b`: the document above is there for context, the other sections are not part of your answer.\n\nPlus court."));
        $answer = $this->json($this->ask($messages, 'cms_section'));

        self::assertSame('b', $answer['id']);
        self::assertSame('cms:richtext', $answer['component']);
        self::assertSame('<p>B.</p><p>Plus court</p>', $this->props($answer)['html']);
    }

    public function testATextIsTheBriefInOneParagraphWithoutItsTone(): void
    {
        $answer = $this->json($this->ask(new MessageBag(Message::ofUser("# What the text is for\n\n# The brief\n\nUn atelier <ouvert> le samedi.\n\nTone: warm")), 'text'));

        self::assertSame('<p>Un atelier &lt;ouvert&gt; le samedi.</p>', $answer['html']);
    }

    public function testAComponentIsACalloutUnderACodeTheSiteDoesNotHold(): void
    {
        $prompt = "# The components the site already has\n\n- `Site:CalloutHoraires` (Call-out): x\n\n# The component asked\n\nHoraires d'ouverture.\n";
        $first = $this->json($this->ask(new MessageBag(Message::ofUser($prompt)), 'site_component'));
        $second = $this->json($this->ask(new MessageBag(Message::ofUser(str_replace('Horaires d', 'Prix d', $prompt))), 'site_component'));

        self::assertSame('CalloutHoraires2', $first['code']);
        self::assertSame('CalloutPrix', $second['code']);
        self::assertSame('component', $first['outcome']);
        self::assertSame(['title', 'body', 'tone'], array_column(json_decode($first['props'], true, 512, \JSON_THROW_ON_ERROR), 'name'));
        self::assertArrayHasKey('title', json_decode($first['sample'], true, 512, \JSON_THROW_ON_ERROR));
        self::assertStringContainsString('{{ props.title }}', $first['template']);
    }

    public function testAChangeOfAComponentKeepsItsCode(): void
    {
        $current = json_encode(['code' => 'CalloutX', 'label' => 'L', 'description' => 'D.', 'props' => '[]', 'sample' => '{}', 'template' => '<p></p>', 'css' => ''], \JSON_THROW_ON_ERROR);
        $answer = $this->json($this->ask(new MessageBag(Message::ofUser("# The component to change\n\nKeep its code, `CalloutX`. Keep the props.\n\n```json\n".$current."\n```\n\n# The change asked\n\nPlus grand.")), 'site_component'));

        self::assertSame('CalloutX', $answer['code']);
        self::assertStringContainsString('Plus grand', $answer['description']);
    }

    public function testWhatItDoesNotKnowIsSaidAndItKeepsWhatItWasAsked(): void
    {
        $platform = new DemonstrationPlatform();
        $platform->invoke('demo-fast', new MessageBag(Message::ofUser('Hello')), ['max_output_tokens' => 5])->asText();

        self::assertSame('demo-fast', $platform->calls()[0]['model']);
        self::assertSame(['max_output_tokens' => 5], $platform->calls()[0]['options']);
        self::assertStringContainsString('demonstration platform', (new DemonstrationPlatform())->invoke('demo-fast', new MessageBag(Message::ofUser('Hello')))->asText());
    }

    private function page(string $prompt): MessageBag
    {
        return new MessageBag(Message::forSystem('System.'), Message::ofUser($prompt));
    }

    /**
     * @param array<string, mixed> $schema
     */
    private function ask(MessageBag $messages, ?string $name = null, array $schema = []): string
    {
        $options = null === $name ? [] : ['response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => $name, 'schema' => $schema]]];

        return (new DemonstrationPlatform())->invoke('demo-standard', $messages, $options)->asText();
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $text): array
    {
        return json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $section
     *
     * @return array<string, mixed>
     */
    private function props(array $section): array
    {
        return json_decode((string) $section['props'], true, 512, \JSON_THROW_ON_ERROR);
    }
}
