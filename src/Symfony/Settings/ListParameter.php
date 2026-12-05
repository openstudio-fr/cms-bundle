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

namespace OpenStudio\CmsBundle\Symfony\Settings;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * Reads a parameter of the bundle that holds a list. The parameter may be given by an environment variable
 * (`%env(json:NAME)%`, `%env(csv:NAME)%`): its value is only known when the container runs, so what the tree of
 * `openstudio_cms:` cannot check when the container is built is checked here, at the first read, and a value that cannot be read
 * is refused with the name of the parameter (Symfony names the variable alone: "Invalid JSON env var").
 */
final class ListParameter
{
    /**
     * The value of a parameter that is set, whatever it holds.
     *
     * @throws \InvalidArgumentException when the variable of the parameter is not set or cannot be decoded
     */
    public static function read(ParameterBagInterface $parameters, string $name): mixed
    {
        try {
            return $parameters->get($name);
        } catch (\Exception $failure) {
            // `EnvNotFoundException` (the variable is not set) and `RuntimeException` ("Invalid JSON env var") come out of the
            // processors the container runs when it reads the parameter, which `ParameterBagInterface::get()` does not declare.
            throw new \InvalidArgumentException(\sprintf('The parameter "%s" could not be read: %s', $name, $failure->getMessage()), 0, $failure);
        }
    }

    /**
     * The elements of a parameter that must be a list of strings, null when it is not set.
     *
     * @param bool $nonEmptyElements whether an element must be a string that holds something
     *
     * @return list<string>|null
     *
     * @throws \InvalidArgumentException when the value is not a list of strings
     */
    public static function strings(ParameterBagInterface $parameters, string $name, bool $nonEmptyElements): ?array
    {
        if (!$parameters->has($name)) {
            return null;
        }

        $value = self::read($parameters, $name);

        if (!\is_array($value) || !array_is_list($value)) {
            throw new \InvalidArgumentException(\sprintf('The parameter "%s" must be a list of strings.', $name));
        }

        foreach ($value as $element) {
            if (!\is_string($element) || ($nonEmptyElements && '' === trim($element))) {
                throw new \InvalidArgumentException(\sprintf('The parameter "%s" must hold only %sstrings.', $name, $nonEmptyElements ? 'non-empty ' : ''));
            }
        }

        return $value;
    }
}
