<?php

declare(strict_types=1);

namespace Typo3Fractal\Scenario;

use InvalidArgumentException;
use Typo3Fractal\Validation\ContractLimits;

final readonly class TextNode implements ScenarioNode
{
    public function __construct(
        public string $text,
    ) {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidArgumentException('Scenario text must be valid UTF-8.');
        }
        if (strlen($text) > ContractLimits::MAX_TEXT_BYTES) {
            throw new InvalidArgumentException('Scenario text exceeds the version-1 byte limit.');
        }
    }

    /**
     * @return array{type: 'text', text: string}
     */
    public function toArray(): array
    {
        return [
            'type' => 'text',
            'text' => $this->text,
        ];
    }

    /**
     * @return array{type: 'text', text: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
