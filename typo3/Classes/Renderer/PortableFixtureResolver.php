<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Renderer;

use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;
use TYPO3\CMS\Core\LinkHandling\TypolinkParameter;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Service\ImageService;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Renderer\PortableArgumentResolverInterface;
use Typo3Fractal\Renderer\PortableComponentDefinition;
use Typo3Fractal\Renderer\PreviewUrlResolver;

/** Bind only declared portable file fixtures and known component argument types at render time. */
final readonly class PortableFixtureResolver implements PortableArgumentResolverInterface
{
    /** @var array<string,array<string,true>> */
    private array $typolinkArguments;
    /** @var \WeakMap<object,mixed> */
    private \WeakMap $portableValues;

    /**
     * @param array<string|int,mixed> $files
     * @param list<ComponentDefinition> $components
     */
    public function __construct(
        private ?ImageService $images = null,
        private array $files = [],
        array $components = [],
        private ?TypoLinkCodecService $linkCodec = null,
    ) {
        $types = [];
        foreach ($components as $component) {
            if (!$component instanceof ComponentDefinition) {
                throw new \InvalidArgumentException('Portable argument binding requires discovered component definitions.');
            }
            foreach ($component->arguments as $argument) {
                if (PortableComponentDefinition::isTypolinkType($argument->type)) {
                    $types[$component->identifier][$argument->name] = true;
                }
            }
        }
        $this->typolinkArguments = $types;
        $this->portableValues = new \WeakMap();
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function resolve(string $componentIdentifier, array $arguments): array
    {
        $nodes = 0;
        foreach ($arguments as $key => $value) {
            $arguments[$key] = isset($this->typolinkArguments[$componentIdentifier][$key])
                ? $this->typolink($value)
                : $this->value($value, 0, $nodes);
        }
        return $arguments;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function portable(array $arguments): array
    {
        $nodes = 0;
        foreach ($arguments as $key => $value) {
            $arguments[$key] = $this->portableValue($value, 0, $nodes);
        }
        return $arguments;
    }

    private function portableValue(mixed $value, int $depth, int &$nodes): mixed
    {
        if (++$nodes > 5000 || $depth > 20) {
            throw new \InvalidArgumentException('Portable argument inspection exceeds the render limits.');
        }
        if (is_object($value) && isset($this->portableValues[$value])) {
            return $this->portableValues[$value];
        }
        $object = $value instanceof \stdClass;
        if ($object) {
            $value = get_object_vars($value);
        }
        if (!is_array($value)) {
            return $value;
        }
        foreach ($value as $key => $child) {
            $value[$key] = $this->portableValue($child, $depth + 1, $nodes);
        }
        return $object ? (object)$value : $value;
    }

    private function typolink(mixed $value): mixed
    {
        if ($value === null || $value instanceof TypolinkParameter) {
            return $value;
        }
        if (!is_string($value) || strlen($value) > 8192 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new \InvalidArgumentException('A portable TypolinkParameter requires a bounded link string.');
        }
        $codec = $this->linkCodec ?? GeneralUtility::makeInstance(TypoLinkCodecService::class);
        $parts = $codec->decode($value);
        $url = (string)($parts['url'] ?? '');
        $urls = new PreviewUrlResolver();
        if (str_starts_with($url, 't3://')) {
            $parsed = parse_url($url);
            if (!is_array($parsed) || isset($parsed['user']) || isset($parsed['pass']) || preg_match('/[\x00-\x20\x7F]/', rawurldecode($url))) {
                throw new \InvalidArgumentException('Invalid portable TYPO3 link reference.');
            }
            if (!in_array($parsed['host'] ?? '', ['page', 'file', 'email', 'url'], true)) {
                throw new \InvalidArgumentException('This portable TYPO3 link handler requires a project integration.');
            }
            if (($parsed['host'] ?? '') === 'url') {
                parse_str($parsed['query'] ?? '', $query);
                $urls->safeUrl((string)($query['url'] ?? ''));
            }
        } else {
            $urls->safeUrl($url);
        }
        $parameter = TypolinkParameter::createFromTypolinkParts($parts);
        $this->portableValues[$parameter] = $value;
        return $parameter;
    }

    private function value(mixed $value, int $depth, int &$nodes): mixed
    {
        if (++$nodes > 5000 || $depth > 20) {
            throw new \InvalidArgumentException('Portable fixture input exceeds the render limits.');
        }
        $object = $value instanceof \stdClass;
        if ($object) {
            $value = get_object_vars($value);
        }
        if (!is_array($value)) {
            return $value;
        }
        if (array_key_exists('__fractalFile', $value)) {
            $id = $value['__fractalFile'];
            if (count($value) !== 1 || !is_string($id)) {
                throw new \InvalidArgumentException('A portable file fixture requires exactly one string __fractalFile ID.');
            }
            $identifier = $this->files[$id]['resourceIdentifier'] ?? null;
            if (!is_string($identifier) || preg_match('~^EXT:[a-z0-9_]+/Resources/Public/[A-Za-z0-9_./-]+$~D', $identifier) !== 1 || str_contains($identifier, '..')) {
                throw new \InvalidArgumentException('Configure a public EXT: resourceIdentifier for portable fixture ' . $id . '.');
            }
            // TYPO3 owns resource resolution and processing; this bridge creates no fake FAL object.
            if ($this->images === null) {
                throw new \InvalidArgumentException('Portable file fixtures require the native TYPO3 ImageService.');
            }
            // FAL caches files by UID. A real-object clone preserves the native
            // file behavior while giving each portable selection its own identity.
            $file = clone $this->images->getImage($identifier, null, false);
            $this->portableValues[$file] = (object)['__fractalFile' => $id];
            return $file;
        }
        foreach ($value as $key => $child) {
            $value[$key] = $this->value($child, $depth + 1, $nodes);
        }
        return $object ? (object)$value : $value;
    }
}
