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

use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\ModelCatalog\ModelCatalogInterface;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\DeferredResult;
use Symfony\AI\Platform\Result\ResultInterface;
use Symfony\AI\Platform\Test\MockPlatformFactory;

/**
 * The platform of the demonstration host when it runs the AI (`DEMO_AI=mock`): the simulated platform of
 * `symfony/ai-platform`, so that no key and no network are needed. It answers each call with the next answer it was
 * given, or with a short text naming the model when it was given none, and keeps what it was asked (the model, the
 * message bag and the options, as the gateway sent them) for the tests to read.
 */
final class SimulatedPlatform implements PlatformInterface
{
    private readonly PlatformInterface $platform;

    /** @var list<ResultInterface|string|\Throwable> */
    private array $script = [];

    /** @var list<array{model: string, input: array<mixed>|string|object, options: array<string, mixed>}> */
    private array $calls = [];

    public function __construct()
    {
        $this->platform = MockPlatformFactory::createPlatform($this->answer(...));
    }

    /**
     * What the platform answers to the next calls, in order: a result, a text, or an error it raises.
     */
    public function script(ResultInterface|string|\Throwable ...$answers): void
    {
        $this->script = [...$this->script, ...$answers];
    }

    /**
     * @return list<array{model: string, input: array<mixed>|string|object, options: array<string, mixed>}>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    public function reset(): void
    {
        $this->script = [];
        $this->calls = [];
    }

    public function invoke(string|Model $model, array|string|object $input, array $options = []): DeferredResult
    {
        $this->calls[] = ['model' => \is_string($model) ? $model : $model->getName(), 'input' => $input, 'options' => $options];

        return $this->platform->invoke($model, $input, $options);
    }

    public function getModelCatalog(): ModelCatalogInterface
    {
        return $this->platform->getModelCatalog();
    }

    /**
     * @param array<mixed>|string|object $input
     * @param array<string, mixed>       $options
     */
    private function answer(Model $model, array|string|object $input, array $options): ResultInterface|string
    {
        $next = array_shift($this->script) ?? \sprintf('Simulated answer of %s.', $model->getName());

        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }
}
