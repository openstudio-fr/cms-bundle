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

namespace App\Ai;

use OpenStudio\CmsBundle\Symfony\Ai\UntrustedEnvelope;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\ModelCatalog\ModelCatalogInterface;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\DeferredResult;
use Symfony\AI\Platform\Result\ResultInterface;
use Symfony\AI\Platform\Result\Stream\Delta\TextDelta;
use Symfony\AI\Platform\Result\StreamResult;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\AI\Platform\TokenUsage\TokenUsage;

/**
 * The platform of the demonstration host when it runs the AI for a visitor (`DEMO_AI=demo`): no key, no network, and an
 * answer that fits what was asked, so that a page can be written from a brief in a browser.
 *
 * It reads what the request carries, never a script: the name of the output schema (`cms_page`, `cms_section`, `text`,
 * `site_component`), the first message of the user (the page, the brief, the document the page holds) and the option
 * `stream`. It answers a page from a brief, a change of the page, a section written again, a text and a component, each
 * valid for the generator that receives it, and `reference` to the judge of a joined file. It takes no tool: the tools
 * offered (`make_component`, `read_url`, `search_media`) are never called, so a page it writes holds no picture, no
 * product and no component of its own. A translation comes back as its source: a language cannot be simulated.
 *
 * It keeps what it was asked like the simulated platform of the tests (`SimulatedPlatform`, `DEMO_AI=mock`), which it
 * wraps and which is unchanged.
 */
final class DemonstrationPlatform implements PlatformInterface
{
    /** The answer is cut in pieces of this many characters when the call asks for a stream. */
    private const int PIECE = 48;

    private readonly SimulatedPlatform $simulated;

    public function __construct()
    {
        $this->simulated = new SimulatedPlatform();
    }

    /**
     * @return list<array{model: string, input: array<mixed>|string|object, options: array<string, mixed>}>
     */
    public function calls(): array
    {
        return $this->simulated->calls();
    }

    public function reset(): void
    {
        $this->simulated->reset();
    }

    public function invoke(string|Model $model, array|string|object $input, array $options = []): DeferredResult
    {
        $this->simulated->script($this->answer($input, $options));

        return $this->simulated->invoke($model, $input, $options);
    }

    public function getModelCatalog(): ModelCatalogInterface
    {
        return $this->simulated->getModelCatalog();
    }

    /**
     * @param array<mixed>|string|object $input
     * @param array<string, mixed>       $options
     */
    private function answer(array|string|object $input, array $options): ResultInterface
    {
        $text = self::promptText($input);
        $schema = $options['response_format']['json_schema']['name'] ?? null;
        $json = $options['response_format']['json_schema']['schema'] ?? [];

        $answer = match (true) {
            'cms_page' === $schema => self::page($text, \is_array($json) ? $json : []),
            'cms_section' === $schema => self::section($text),
            'text' === $schema => self::text($text),
            'site_component' === $schema => self::component($text),
            str_starts_with($text, 'Classify the file joined to the request.') => 'reference',
            default => 'This is the demonstration platform: it answers a page, a text, a component and the judge of a file, nothing else.',
        };

        if (!($options['stream'] ?? false)) {
            return new TextResult($answer);
        }

        return new StreamResult((static function () use ($answer): \Generator {
            foreach (mb_str_split($answer, self::PIECE) as $piece) {
                yield new TextDelta($piece);
            }

            yield new TokenUsage(promptTokens: max(1, intdiv(mb_strlen($answer), 4)), completionTokens: max(1, intdiv(mb_strlen($answer), 4)));
        })());
    }

    /**
     * The last message of the user that is not an untrusted text wrapped by the port: the prompt of the generator,
     * which follows the earlier turns of the thread of a page when there are some.
     *
     * @param array<mixed>|string|object $input
     */
    private static function promptText(array|string|object $input): string
    {
        if (\is_string($input)) {
            return $input;
        }

        if (!$input instanceof MessageBag) {
            return '';
        }

        $prompt = '';

        foreach ($input->getMessages() as $message) {
            if ($message instanceof UserMessage && !$message->getMetadata()->has(UntrustedEnvelope::MESSAGE_MARK)) {
                $prompt = (string) $message->asText();
            }
        }

        return $prompt;
    }

    /**
     * @param array<string, mixed> $schema what the answer is held to: the optional keys it asks for are written
     */
    private static function page(string $prompt, array $schema): string
    {
        $english = self::isEnglish($prompt, 'page');
        $toldInEnglish = self::isEnglish($prompt, 'editor');

        if (str_contains($prompt, "# The change asked\n\nAnswer with the whole document again")) {
            $document = self::heldDocument($prompt);
            $change = self::textAfter($prompt, "again, changed as asked and nothing else: keep every section the change does not concern exactly as it is, ids included.\n\n");
            $document['sections'] = array_values(array_filter($document['sections'], static fn (array $section): bool => 'demo-revision' !== $section['id']));
            $document['sections'][] = self::richtext('demo-revision', '<p>'.self::escape(($english ? 'Changed as asked: ' : 'Modifié comme demandé : ').self::sentence($change)).'</p>');

            return self::encode(self::withAsked($document, $schema, $change, $toldInEnglish));
        }

        if (str_contains($prompt, "# The task\n\nWrite this document in")) {
            return self::encode(self::withAsked(self::heldDocument($prompt), $schema, '', $toldInEnglish));
        }

        $brief = self::textAfter($prompt, "Write the whole page from this brief:\n\n");
        $subject = self::sentence($brief);
        $title = self::capitalized(self::shortened($subject, 60));
        $items = \array_slice(array_values(array_filter(array_map('trim', preg_split('/[.;\n]+/u', $brief) ?: []), static fn (string $part): bool => '' !== $part)), 0, 4);
        $list = '<ul>'.implode('', array_map(static fn (string $item): string => '<li>'.self::escape(self::capitalized(self::shortened($item, 90))).'</li>', [] === $items ? [$subject] : $items)).'</ul>';

        $document = ['version' => 1, 'sections' => [
            ['id' => 'intro-title', 'component' => 'cms:heading', 'props' => ['text' => $title, 'level' => 'h2']],
            self::richtext('intro', '<p>'.self::escape(self::shortened($brief, 400)).'</p>'),
            ['id' => 'points-title', 'component' => 'cms:heading', 'props' => ['text' => $english ? 'What it covers' : 'Ce que la page couvre', 'level' => 'h2']],
            self::richtext('points', $list),
        ]];

        return self::encode(self::withAsked($document, $schema, $brief, $toldInEnglish));
    }

    /** Whether the prompt names English, or no language it knows, as the language of the page or of the editor. */
    private static function isEnglish(string $prompt, string $of): bool
    {
        return 1 !== preg_match('/^- Language of the '.$of.': [^\n]*?\(`(?:fr|de)/m', $prompt);
    }

    /**
     * One section written again: the section the prompt names, taken from the document it holds, with the change said in its text.
     */
    private static function section(string $prompt): string
    {
        preg_match('/Write the section `([^`]+)` again/', $prompt, $found);
        $id = $found[1] ?? 'content';
        $change = self::textAfter($prompt, 'with the id `'.$id."`: the document above is there for context, the other sections are not part of your answer.\n\n");
        $held = null;

        foreach (self::heldDocument($prompt)['sections'] as $section) {
            if ($section['id'] === $id) {
                $held = $section;
            }
        }

        $held ??= self::richtext($id, '<p></p>');
        $note = self::sentence($change);

        if ('cms:richtext' === $held['component']) {
            $held['props']['html'] = (string) ($held['props']['html'] ?? '').'<p>'.self::escape($note).'</p>';
        } elseif ('cms:heading' === $held['component']) {
            $held['props']['text'] = self::shortened(self::capitalized($note), 120);
        }

        return self::encodeSection($held);
    }

    private static function text(string $prompt): string
    {
        $brief = trim(preg_split('/\n\n(Tone|Audience): /', self::textAfter($prompt, "# The brief\n\n"))[0] ?? '');

        return json_encode(['html' => '<p>'.self::escape(self::shortened($brief, 600)).'</p>'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * A new component (a call-out with a heading and a text) named after the request, under a code no component of the site holds; a
     * change of a component comes back as it was, its description saying the change.
     */
    private static function component(string $prompt): string
    {
        if (preg_match('/Keep its code, `([A-Za-z0-9]+)`/', $prompt, $kept) && preg_match('/```json\n(.*?)\n```/s', $prompt, $block)) {
            $current = json_decode($block[1], true);

            if (\is_array($current)) {
                $current['description'] = trim((string) ($current['description'] ?? '').' Changed: '.self::shortened(self::sentence(self::textAfter($prompt, '# The change asked'."\n\n")), 120));
                $current['code'] = $kept[1];

                return json_encode($current + ['outcome' => 'component', 'existing' => '', 'reason' => '', 'css' => ''], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
            }
        }

        $request = self::textAfter($prompt, "# The component asked\n\n");
        preg_match_all('/`Site:([A-Za-z0-9]+)`/', $prompt, $taken);
        $word = preg_match('/\p{L}{3,}/u', (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $request), $first) ? ucfirst(strtolower($first[0])) : 'Notice';
        $base = 'Callout'.preg_replace('/[^A-Za-z]/', '', mb_substr($word, 0, 20));
        $code = $base;

        for ($number = 2; \in_array($code, $taken[1], true); ++$number) {
            $code = $base.$number;
        }

        $props = [
            ['name' => 'title', 'type' => 'text', 'label' => 'Heading', 'max' => 120],
            ['name' => 'body', 'type' => 'html', 'label' => 'Text'],
            ['name' => 'tone', 'type' => 'choice', 'label' => 'Tone', 'choices' => ['light' => 'Light', 'dark' => 'Dark'], 'default' => 'light'],
        ];
        $sample = ['title' => self::capitalized(self::shortened(self::sentence($request), 60)), 'body' => '<p>'.self::escape(self::shortened(self::sentence($request), 160)).'</p>', 'tone' => 'light'];

        return json_encode([
            'outcome' => 'component',
            'existing' => '',
            'reason' => '',
            'code' => $code,
            'label' => 'Call-out',
            'description' => 'A short call-out with a heading and a text, light or dark: a point a page puts forward between two sections.',
            'props' => json_encode($props, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            'sample' => json_encode($sample, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            'template' => '<aside class="callout callout--{{ props.tone }}">{% if props.title is not empty %}<h3>{{ props.title }}</h3>{% endif %}{{ props.body }}</aside>',
            'css' => '.callout{padding:1rem 1.5rem;border-radius:.5rem;background:#f3f4f6}.callout--dark{background:#1f2937;color:#fff}',
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * The document of the prompt (the block of JSON under "The document the page holds"), its props as arrays.
     *
     * @return array{version: int, sections: list<array{id: string, component: string, props: array<string, mixed>, appearance?: array<string, mixed>}>}
     */
    private static function heldDocument(string $prompt): array
    {
        $decoded = preg_match('/```json\n(.*?)\n```/s', $prompt, $block) ? json_decode($block[1], true) : null;
        $sections = \is_array($decoded) && \is_array($decoded['sections'] ?? null) ? array_values($decoded['sections']) : [];

        return ['version' => 1, 'sections' => $sections];
    }

    /**
     * The optional keys the schema asks for, written: titles of the search engines and of the page are the subject, the fields none.
     *
     * @param array{version: int, sections: list<array<string, mixed>>} $document
     * @param array<string, mixed>                                      $schema
     *
     * @return array<string, mixed>
     */
    private static function withAsked(array $document, array $schema, string $brief, bool $toldInEnglish): array
    {
        $properties = \is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $subject = self::capitalized(self::shortened(self::sentence($brief), 60));
        $asked = [
            'meta_title' => $subject,
            'meta_description' => self::shortened(self::sentence($brief), 150),
            'title' => $subject,
            'summary' => '<p>'.self::escape(self::shortened(self::sentence($brief), 200)).'</p>',
            'description' => '<p>'.self::escape(self::shortened($brief, 400)).'</p>',
            'og_title' => $subject,
            'og_description' => self::shortened(self::sentence($brief), 150),
            'fields' => '{}',
            'reply' => $toldInEnglish ? 'This is the demonstration platform: the page is written from the request, word for word.' : 'Ceci est la plateforme de démonstration : la page est écrite à partir de la demande, mot pour mot.',
        ];

        foreach ($asked as $key => $value) {
            if (isset($properties[$key])) {
                $document[$key] = $value;
            }
        }

        return $document;
    }

    /**
     * @return array{id: string, component: string, props: array<string, mixed>}
     */
    private static function richtext(string $id, string $html): array
    {
        return ['id' => $id, 'component' => 'cms:richtext', 'props' => ['html' => $html]];
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function encode(array $document): string
    {
        $document['sections'] = array_map(self::answerSection(...), $document['sections']);

        return json_encode($document, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<string, mixed> $section
     */
    private static function encodeSection(array $section): string
    {
        return json_encode(self::answerSection($section), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * A section as the model writes it: its props a JSON object written as a string.
     *
     * @param array<string, mixed> $section
     *
     * @return array<string, mixed>
     */
    private static function answerSection(array $section): array
    {
        $props = \is_array($section['props'] ?? null) ? $section['props'] : [];
        $section['props'] = json_encode([] === $props ? new \stdClass() : $props, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);

        return $section;
    }

    /** What follows a marker of the prompt, up to the next heading of it. */
    private static function textAfter(string $prompt, string $marker): string
    {
        $position = strpos($prompt, $marker);

        if (false === $position) {
            return '';
        }

        $rest = substr($prompt, $position + \strlen($marker));
        $end = strpos($rest, "\n\n# ");

        return trim(false === $end ? $rest : substr($rest, 0, $end));
    }

    /** The first sentence of a text, on one line. */
    private static function sentence(string $text): string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', $text));
        $first = preg_split('/(?<=[.!?])\s/u', $line, 2)[0] ?? $line;

        return '' === $first ? 'Demonstration' : rtrim($first, '.');
    }

    private static function shortened(string $text, int $length): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) <= $length ? $text : rtrim(mb_substr($text, 0, $length - 1)).'…';
    }

    private static function capitalized(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_HTML5);
    }
}
