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

namespace App\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * The sign-in screen of the demonstration host, where the core sends an
 * administrator who is not signed in; the firewall reads the form it posts
 * and sends them back to `_target_path`.
 */
final readonly class SignInController
{
    public function __invoke(Request $request, AuthenticationUtils $authentication): Response
    {
        $error = null === $authentication->getLastAuthenticationError() ? '' : '<p>Wrong name or password.</p>';
        $target = htmlspecialchars((string) $request->query->get('_target_path', '/'), \ENT_QUOTES);
        $name = htmlspecialchars($authentication->getLastUsername(), \ENT_QUOTES);

        return new Response(<<<HTML
            <!doctype html>
            <html lang="en"><head><meta charset="utf-8"><title>Sign in</title></head><body>
            {$error}
            <form method="post">
                <label>Name <input name="_username" value="{$name}" autocomplete="username"></label>
                <label>Password <input type="password" name="_password" autocomplete="current-password"></label>
                <input type="hidden" name="_target_path" value="{$target}">
                <button>Sign in</button>
            </form>
            </body></html>
            HTML);
    }
}
