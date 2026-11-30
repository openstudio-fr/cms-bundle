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

namespace OpenStudio\CmsBundle\Partial\Admin;

use OpenStudio\CmsBundle\Locale\ShopLanguages;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Partial\Catalogue\PickableItem;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The answer every searched source of the pickers gives, whatever it lists (pages, products, categories, contents,
 * folders): `?q=` the items matching the text an editor typed, `?id=` the item already chosen, online or not, `?locale=`
 * the language the items are named in. Both answer the list of `{id, name}` every reference source answers, with
 * `label` and `path` for a list that shows where each item sits; a search also says in `X-Total-Count` how many items
 * it matched, so the editor can tell the list is only the start of them.
 */
final readonly class SourceAnswers
{
    /** How many items matched the search, of which the answer lists the first. */
    public const string TOTAL_HEADER = 'X-Total-Count';

    public function __construct(
        private ShopLanguages $languages,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Without a text, the first items: the list an editor opens before typing,
     * which the total tells is only the start when there are more.
     *
     * @param \Closure(int, string): ?PickableItem         $find
     * @param \Closure(string, string): list<PickableItem> $search
     * @param \Closure(string, string): int                $total
     */
    public function answer(Request $request, \Closure $find, \Closure $search, \Closure $total): Response
    {
        $locale = $this->locale($request);

        if ($request->query->has('id')) {
            $item = $find($request->query->getInt('id'), $locale);

            return new JsonResponse(null === $item ? [] : [$this->option($item, $locale)]);
        }

        $text = trim($request->query->getString('q'));
        $items = array_map(fn (PickableItem $item): array => $this->option($item, $locale), $search($text, $locale));

        return new JsonResponse($items, Response::HTTP_OK, [self::TOTAL_HEADER => (string) $total($text, $locale)]);
    }

    /**
     * The language the records are named in: the one of the screen asking
     * (`?locale=`, the language being edited, which the screen sees in its
     * other fields), if the shop has it; the one of the back office otherwise.
     */
    private function locale(Request $request): string
    {
        $asked = $request->query->getString('locale');

        return '' !== $asked && $this->languages->exists($asked) ? $asked : $request->getLocale();
    }

    /**
     * `name` is what a field shows once the item is chosen; a list shows
     * `label` with `path` under it, where the item sits, its state after it. A source that has
     * neither leaves them out, and a reader that knows only `name` reads it.
     *
     * @return array{id: int, name: string, label?: string, path?: string}
     */
    private function option(PickableItem $item, string $locale): array
    {
        $message = match (true) {
            $item->binned => 'In the bin: %name%',
            !$item->online => 'Offline, not shown on the page: %name%',
            default => null,
        };
        $said = fn (string $name): string => null === $message
            ? $name
            : $this->translator->trans($message, ['%name%' => $name], TranslationDomain::NAME, $locale);

        // In a list, the state follows the title, so the list still reads in
        // the order of the titles.
        $after = match (true) {
            $item->binned => '%name% (in the bin)',
            !$item->online => '%name% (offline)',
            default => null,
        };
        $listed = fn (string $label): string => null === $after
            ? $label
            : $this->translator->trans($after, ['%name%' => $label], TranslationDomain::NAME, $locale);

        return array_filter([
            'id' => $item->id,
            'name' => $said($item->name),
            'label' => null === $item->label ? null : $listed($item->label),
            'path' => $item->path,
        ], static fn (mixed $value): bool => null !== $value);
    }
}
