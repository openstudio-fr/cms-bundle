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

namespace OpenStudio\CmsBundle\Settings\Style;

use OpenStudio\CmsBundle\Settings\FontStacks;

/**
 * What a site chose in the place of its theme, by CSS variable. A variable that is not here keeps what the theme gives
 * it, today and after an update of the theme.
 */
final readonly class StyleChoices
{
    /**
     * @param array<string, string> $values
     */
    private function __construct(
        public array $values,
    ) {
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * Keeps what is well formed, and drops the rest: `refusedIn()` says what that was.
     *
     * @param array<array-key, mixed> $values as stored, posted or read in a file
     */
    public static function fromArray(array $values, FontStacks $stacks): self
    {
        $kept = array_filter($values, static fn (mixed $value, int|string $variable): bool => self::isWellFormed($variable, $value, $stacks), \ARRAY_FILTER_USE_BOTH);
        ksort($kept);

        return new self($kept);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return list<string>
     */
    public static function refusedIn(array $values, FontStacks $stacks): array
    {
        return array_values(array_map(strval(...), array_filter(array_keys($values), static fn (int|string $variable): bool => !self::isWellFormed($variable, $values[$variable], $stacks))));
    }

    /**
     * The choices for these variables alone.
     *
     * @param list<string> $variables
     */
    public function limitedTo(array $variables): self
    {
        return new self(array_intersect_key($this->values, array_flip($variables)));
    }

    /**
     * The same choices, the uploaded fonts under other names; one whose name is null is given back to the theme.
     *
     * @param array<string, ?string> $names by file
     */
    public function withFontFiles(array $names): self
    {
        $values = [];

        foreach ($this->values as $variable => $value) {
            $file = str_starts_with($value, 'file:') ? substr($value, 5) : null;

            if (null === $file || !\array_key_exists($file, $names)) {
                $values[$variable] = $value;
            } elseif (null !== $names[$file]) {
                $values[$variable] = 'file:'.$names[$file];
            }
        }

        return new self($values);
    }

    /**
     * The uploaded fonts these choices write with.
     *
     * @return list<string>
     */
    public function fontFiles(): array
    {
        $files = [];

        foreach ($this->values as $value) {
            if (str_starts_with($value, 'file:')) {
                $files[] = substr($value, 5);
            }
        }

        return array_values(array_unique($files));
    }

    public function isEmpty(): bool
    {
        return [] === $this->values;
    }

    public function equals(self $other): bool
    {
        return $this->values === $other->values;
    }

    private static function isWellFormed(int|string $variable, mixed $value, FontStacks $stacks): bool
    {
        return \is_string($variable) && \is_string($value) && true === StyleKind::of($variable)?->accepts($value, $stacks);
    }
}
