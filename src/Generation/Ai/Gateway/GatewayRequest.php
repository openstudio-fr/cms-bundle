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

namespace OpenStudio\CmsBundle\Generation\Ai\Gateway;

/**
 * A call to the model.
 */
final readonly class GatewayRequest
{
    /**
     * @param list<GatewayMessage> $messages    at least one
     * @param list<UntrustedText>  $untrusted
     * @param list<ToolDefinition> $tools
     * @param string|null          $effort      a value of the core, which the adapter maps to the options of its provider
     * @param string|null          $systemActor the name of a system actor; null lets the host find the signed-in administrator
     */
    public function __construct(
        public string $usage,
        public array $messages,
        public ?string $system = null,
        public array $untrusted = [],
        public ?OutputSchema $schema = null,
        public array $tools = [],
        public ?int $maxOutputTokens = null,
        public ?string $effort = null,
        public ?string $correlationId = null,
        public ?string $systemActor = null,
    ) {
        if ([] === $messages) {
            throw new \InvalidArgumentException('A request holds at least one message.');
        }
    }

    /**
     * The same request with messages added after the ones it has.
     */
    public function withMessages(GatewayMessage ...$messages): self
    {
        return $this->with([...$this->messages, ...$messages], $this->untrusted, $this->schema);
    }

    /**
     * @param list<UntrustedText> $untrusted
     */
    public function withUntrusted(array $untrusted): self
    {
        return $this->with($this->messages, $untrusted, $this->schema);
    }

    public function withSchema(?OutputSchema $schema): self
    {
        return $this->with($this->messages, $this->untrusted, $schema);
    }

    /**
     * @param list<GatewayMessage> $messages
     * @param list<UntrustedText>  $untrusted
     */
    private function with(array $messages, array $untrusted, ?OutputSchema $schema): self
    {
        return new self(
            $this->usage,
            $messages,
            $this->system,
            $untrusted,
            $schema,
            $this->tools,
            $this->maxOutputTokens,
            $this->effort,
            $this->correlationId,
            $this->systemActor,
        );
    }
}
