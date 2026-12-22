<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Scenario\ScenarioConstraints;

final readonly class AuditTarget implements JsonSerializable
{
    public string $readinessUrl;

    public function __construct(
        public string $componentId,
        public string $scenarioId,
        public string $profileId,
        public string $contentDigest,
        public string $visibility = 'private',
    ) {
        if (preg_match('/^[a-z][a-z0-9_-]*:[a-z][A-Za-z0-9]*(?:\.[a-z][A-Za-z0-9]*)*(?:--[a-z][A-Za-z0-9]*)?$/D', $componentId) !== 1) {
            throw new InvalidArgumentException('Audit targets require an alias-qualified component ID.');
        }
        if (!ScenarioConstraints::isScenarioId($scenarioId)
            || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $profileId) !== 1
        ) {
            throw new InvalidArgumentException('Audit targets require stable scenario and profile IDs.');
        }
        if (preg_match('/^sha256:[0-9a-f]{64}$/D', $contentDigest) !== 1) {
            throw new InvalidArgumentException('Audit targets require a SHA-256 content digest.');
        }
        if (!in_array($visibility, ['private', 'public'], true)) {
            throw new InvalidArgumentException('Audit target visibility must be private or public.');
        }
        $this->readinessUrl = '/fractal/audit-ready?' . http_build_query([
            'component' => $componentId,
            'scenario' => $scenarioId,
            'profile' => $profileId,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function forHtml(
        string $componentId,
        string $scenarioId,
        string $profileId,
        string $html,
        string $visibility = 'private',
    ): self {
        return new self($componentId, $scenarioId, $profileId, 'sha256:' . hash('sha256', $html), $visibility);
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'componentId' => $this->componentId,
            'scenarioId' => $this->scenarioId,
            'profileId' => $this->profileId,
            'contentDigest' => $this->contentDigest,
            'visibility' => $this->visibility,
            'readinessUrl' => $this->readinessUrl,
        ];
    }

    public function jsonSerialize(): array { return $this->toArray(); }
}
