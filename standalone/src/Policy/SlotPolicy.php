<?php

declare(strict_types=1);

namespace Typo3Fractal\Policy;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Scenario\ScenarioConstraints;

final readonly class SlotPolicy implements JsonSerializable
{
    /**
     * @param list<string> $componentIdentifiers
     * @param list<string> $categories
     */
    public function __construct(
        public bool $textAllowed,
        private array $componentIdentifiers = [],
        private array $categories = [],
    ) {
        foreach ($componentIdentifiers as $identifier) {
            if (!ScenarioConstraints::isComponentIdentifier($identifier)) {
                throw new InvalidArgumentException('Slot policies require exact component identifiers.');
            }
        }
        foreach ($categories as $category) {
            if (preg_match('/^[a-z][A-Za-z0-9]*$/D', $category) !== 1) {
                throw new InvalidArgumentException('Slot policy categories must be normalized first identifier segments.');
            }
        }
        if (count(array_unique($componentIdentifiers)) !== count($componentIdentifiers)) {
            throw new InvalidArgumentException('Slot policy component identifiers must be unique.');
        }
        if (count(array_unique($categories)) !== count($categories)) {
            throw new InvalidArgumentException('Slot policy categories must be unique.');
        }
    }

    /**
     * @return list<string>
     */
    public function componentIdentifiers(): array
    {
        $identifiers = $this->componentIdentifiers;
        sort($identifiers, SORT_STRING);

        return $identifiers;
    }

    /**
     * @return list<string>
     */
    public function categories(): array
    {
        $categories = $this->categories;
        sort($categories, SORT_STRING);

        return $categories;
    }

    /**
     * @return array{text: bool, components: list<string>, categories: list<string>}
     */
    public function toArray(): array
    {
        return [
            'text' => $this->textAllowed,
            'components' => $this->componentIdentifiers(),
            'categories' => $this->categories(),
        ];
    }

    /**
     * @return array{text: bool, components: list<string>, categories: list<string>}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
