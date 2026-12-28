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

namespace OpenStudio\CmsBundle\Tests\PHPStan;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * The core, under OpenStudio\CmsBundle\, names no class of a host (docs/plans/standalone-bundle.md, step 1).
 * It may name its own classes, the classes of PHP, and those of the libraries listed here, which a
 * Symfony application installs as well. Anything else (Thelia, Propel, the Thelia adapter under
 * TheliaCMS\, a Thelia module, a constant of Thelia such as THELIA_LOCAL_DIR) is refused: a new library
 * joins the list by a decision, not by default.
 *
 * @implements Rule<FileNode>
 */
final class CoreNamesNoHostClassRule implements Rule
{
    private const string CORE = 'OpenStudio\CmsBundle\\';

    /** The tests of the bundle sit under the namespace of the core, and name PHPUnit, PHPStan and the doubles of a host. */
    private const string TESTS = 'OpenStudio\CmsBundle\Tests\\';

    private const array ALLOWED = [
        'OpenStudio\CmsBundle\\',
        'Symfony\\',
        'Doctrine\\',
        'Psr\\',
        'Twig\\',
        // What Composer writes in the vendor/ of every application: the version of the bundle a Symfony host exports.
        'Composer\InstalledVersions',
        'MathiasReker\\',
        'Smalot\\',
        // The variants of the media library in a Symfony host (decided on 2026-11-21).
        'Liip\ImagineBundle\\',
        'Imagine\\',
        // The component showcase, a suggestion of the bundle: its library is registered only where it is installed (decided on 2026-12-04).
        'OpenStudio\UxShowcaseBundle\\',
    ];

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $errors = [];

        foreach ($node->getNodes() as $statement) {
            if (!$statement instanceof Node\Stmt\Namespace_ || null === $statement->name || !str_starts_with($statement->name->toString().'\\', self::CORE)) {
                continue;
            }

            if (str_starts_with($statement->name->toString().'\\', self::TESTS)) {
                continue;
            }

            // The global constants Thelia defines in core/bootstrap.php bind to the host as much as a class.
            foreach ((new NodeFinder())->findInstanceOf($statement->stmts, Node\Expr\ConstFetch::class) as $constant) {
                if (1 === preg_match('/^(THELIA_[A-Z_]+|DS)$/', $constant->name->getLast())) {
                    $errors[] = RuleErrorBuilder::message(\sprintf('%s is a constant of Thelia: the core names no constant of a host.', $constant->name->getLast()))
                        ->identifier('openStudioCms.coreNamesHostConstant')
                        ->line($constant->getStartLine())
                        ->build();
                }
            }

            foreach ((new NodeFinder())->findInstanceOf($statement->stmts, Node\Name::class) as $name) {
                if ($name->isSpecialClassName()) {
                    continue;
                }

                $resolved = ltrim($name->getAttribute('resolvedName', $name)->toString(), '\\');

                if (!str_contains($resolved, '\\') || self::isAllowed($resolved)) {
                    continue;
                }

                $errors[] = RuleErrorBuilder::message(\sprintf('%s is not a class the core may name: the core names no class of a host.', $resolved))
                    ->identifier('openStudioCms.coreNamesHostClass')
                    ->line($name->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    private static function isAllowed(string $name): bool
    {
        foreach (self::ALLOWED as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
