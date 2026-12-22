<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use InvalidArgumentException;

/** Resolves explicit, public preview fixtures without loading TYPO3 or a request. */
final readonly class PreviewUrlResolver
{
    /** @param array<string, mixed> $configuration */
    public function __construct(private array $configuration = [])
    {
        if (isset($configuration['baseUri'])) {
            $base = $configuration['baseUri'];
            if (!is_string($base) || !preg_match('~^https?://~i', $base)) {
                throw new InvalidArgumentException('Standalone preview baseUri must be an absolute HTTP(S) URL.');
            }
            $this->assertUrl($base);
            if (parse_url($base, PHP_URL_QUERY) !== null || parse_url($base, PHP_URL_FRAGMENT) !== null) {
                throw new InvalidArgumentException('Standalone preview baseUri cannot contain a query or fragment.');
            }
        }
        foreach (['pages', 'actions', 'files', 'resources'] as $kind) {
            $mapping = $configuration[$kind] ?? [];
            if (!is_array($mapping)) {
                throw new InvalidArgumentException(sprintf('Standalone preview %s must be a mapping.', $kind));
            }
            foreach ($mapping as $value) {
                $this->validateMappingValue($value, $kind === 'files');
                if ($kind === 'resources' && (parse_url($value, PHP_URL_QUERY) !== null || parse_url($value, PHP_URL_FRAGMENT) !== null)) {
                    throw new InvalidArgumentException('Standalone public resource bases cannot contain query strings or fragments.');
                }
            }
        }
    }

    public function safeUrl(string $url, bool $absolute = false): string
    {
        $this->assertUrl($url);
        if (!$absolute || preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
            return $url;
        }
        $base = $this->configuration['baseUri'] ?? null;
        if (!is_string($base)) {
            throw new InvalidArgumentException('Absolute preview URLs require renderer.viewHelpers.baseUri.');
        }
        $parts = parse_url($base);
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($url, '//')) {
            return $parts['scheme'] . ':' . $url;
        }
        if (str_starts_with($url, '/')) {
            return $origin . $url;
        }
        if (str_starts_with($url, '#') || str_starts_with($url, '?')) {
            return $base . $url;
        }
        return rtrim($base, '/') . '/' . $url;
    }

    public function file(mixed $file, bool $absolute = false): string
    {
        if (is_array($file)) {
            $url = $file['url'] ?? null;
            if (!is_string($url)) {
                throw new InvalidArgumentException('Standalone file fixtures require a public url.');
            }
            return $this->safeUrl($url, $absolute);
        }
        if (!is_string($file) && !is_int($file)) {
            throw new InvalidArgumentException('Standalone files must be a fixture ID, public URL or data-only file fixture.');
        }
        $mapped = $this->configuration['files'][$file] ?? null;
        if ($mapped !== null) {
            return $this->safeUrl(is_string($mapped) ? $mapped : $mapped['url'], $absolute);
        }
        $file = (string)$file;
        if (str_starts_with($file, 'EXT:')) {
            return $this->resource($file, '', $absolute);
        }
        if ($file === '' || ctype_digit($file) || (!str_contains($file, '/') && !str_contains($file, '.'))) {
            throw new InvalidArgumentException(sprintf('No Standalone file fixture for "%s"; configure renderer.viewHelpers.files.', $file));
        }
        return $this->safeUrl($file, $absolute);
    }

    public function resource(string $path, string $extensionName = '', bool $absolute = false): string
    {
        if (str_starts_with($path, 'EXT:')) {
            if (!preg_match('~^EXT:([a-z0-9_]+)/Resources/Public/(.+)$~D', $path, $matches)) {
                throw new InvalidArgumentException('Standalone EXT: resources must be inside Resources/Public.');
            }
            $extensionName = $matches[1];
            $path = $matches[2];
        }
        $extensionName = strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', $extensionName));
        $resources = $this->configuration['resources'] ?? [];
        if ($extensionName === '' && count($resources) === 1) {
            $extensionName = (string)array_key_first($resources);
        }
        $base = $resources[$extensionName] ?? null;
        if (!is_string($base)) {
            throw new InvalidArgumentException(sprintf('No Standalone public resource base for "%s"; configure renderer.viewHelpers.resources.', $extensionName));
        }
        $decoded = rawurldecode($path);
        if ($decoded === '' || preg_match('~(^|/)\.\.?(/|$)|[\\\\\x00-\x20]|^[/:]|[?#]~', $decoded)) {
            throw new InvalidArgumentException('Standalone resource paths must remain relative to the public resource base.');
        }
        return $this->safeUrl(rtrim($base, '/') . '/' . $path, $absolute);
    }

    /** @param array<string, mixed> $arguments */
    public function resolve(string $operation, array $arguments): string
    {
        return match ($operation) {
            'external' => $this->external((string)$arguments['uri'], (string)($arguments['defaultScheme'] ?? 'https')),
            'page' => $this->page($arguments),
            'action' => $this->action($arguments),
            'resource' => $this->resource((string)$arguments['path'], (string)($arguments['extensionName'] ?? ''), (bool)($arguments['absolute'] ?? false)),
            'typolink' => $this->typolink($arguments['parameter'], $arguments)['url'],
            default => throw new InvalidArgumentException('Unknown Standalone URL operation.'),
        };
    }

    /** @param array<string, mixed> $options @return array{url:string,target:string,class:string,title:string} */
    public function typolink(mixed $parameter, array $options = []): array
    {
        if (!is_string($parameter) && !is_int($parameter)) {
            throw new InvalidArgumentException('Standalone typolink parameters must be strings or numeric page identities.');
        }
        $parameter = (string)$parameter;
        $this->assertNoRequestInheritance($options);
        $parts = str_getcsv(trim($parameter), ' ', '"', '');
        $parts = array_values(array_filter($parts, static fn (mixed $part): bool => $part !== '' && $part !== null));
        if (count($parts) > 5 || $parts === []) {
            throw new InvalidArgumentException('Standalone typolink requires a destination and at most four parameter fields.');
        }
        $destination = (string)$parts[0];
        $query = [];
        $section = '';
        $language = $options['language'] ?? null;
        if (str_starts_with($destination, 't3://')) {
            $parsed = parse_url($destination);
            if (!is_array($parsed) || isset($parsed['user']) || isset($parsed['pass'])) {
                throw new InvalidArgumentException('Invalid Standalone t3:// link.');
            }
            parse_str($parsed['query'] ?? '', $query);
            $section = $parsed['fragment'] ?? '';
            $handler = $parsed['host'] ?? '';
            if ($handler === 'page') {
                $destination = (string)($query['uid'] ?? '');
                $pageType = (int)($query['type'] ?? 0);
                $language ??= $query['language'] ?? null;
                unset($query['uid'], $query['type'], $query['language']);
                $url = $this->page(['pageUid' => $destination, 'pageType' => $pageType, 'language' => $language]);
            } elseif ($handler === 'file') {
                $url = $this->file($query['uid'] ?? '');
                unset($query['uid']);
            } elseif ($handler === 'email') {
                $url = $this->email((string)($query['email'] ?? $query['identifier'] ?? ''));
                unset($query['email'], $query['identifier']);
            } elseif ($handler === 'url' && isset($query['url']) && is_string($query['url'])) {
                $url = $this->safeUrl($query['url']);
                unset($query['url']);
            } else {
                throw new InvalidArgumentException('Standalone typolink supports t3://page, file, email and url; other handlers need native TYPO3.');
            }
        } elseif (preg_match('/^(\d+)(?:,(\d+))?(?:#(.*))?$/D', $destination, $matches)) {
            $url = $this->page(['pageUid' => $matches[1], 'pageType' => (int)($matches[2] ?? 0), 'language' => $language]);
            $section = $matches[3] ?? '';
        } elseif (filter_var($destination, FILTER_VALIDATE_EMAIL)) {
            $url = $this->email($destination);
        } else {
            if ($language !== null && $language !== '' && $language !== 'current') {
                throw new InvalidArgumentException('Standalone language routing requires a mapped page destination.');
            }
            if (str_starts_with($destination, 'EXT:') || isset($this->configuration['files'][$destination])) {
                $url = $this->file($destination);
            } elseif (preg_match('~^(?:https?://|ftp://|mailto:|tel:|/|#|\?)~i', $destination) || str_contains($destination, ':')) {
                $url = $this->safeUrl($destination);
            } elseif (str_contains($destination, '/') && !preg_match('~^[^/]+\.[^/]+(?:/|$)~D', $destination)) {
                $url = $this->safeUrl($destination);
            } else {
                $url = $this->external($destination);
            }
        }
        foreach ([(string)($parts[4] ?? ''), (string)($options['additionalParams'] ?? '')] as $additional) {
            $parsedQuery = [];
            parse_str(ltrim($additional, '?&'), $parsedQuery);
            $query = array_replace_recursive($query, $parsedQuery);
        }
        return [
            'url' => $this->decorate($url, $query, $section, (bool)($options['absolute'] ?? false)),
            'target' => ($parts[1] ?? '-') === '-' ? '' : (string)$parts[1],
            'class' => ($parts[2] ?? '-') === '-' ? '' : (string)$parts[2],
            'title' => ($parts[3] ?? '-') === '-' ? '' : (string)$parts[3],
        ];
    }

    /** @param array<string, mixed> $headers */
    public function email(string $email, array $headers = []): string
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)) {
            throw new InvalidArgumentException('Standalone email links require a valid email address.');
        }
        $headers = array_filter($headers, static fn (mixed $value): bool => $value !== '' && $value !== null);
        foreach (['cc', 'bcc'] as $kind) {
            foreach (explode(',', (string)($headers[$kind] ?? '')) as $address) {
                if ($address !== '' && !filter_var(trim($address), FILTER_VALIDATE_EMAIL)) {
                    throw new InvalidArgumentException('Standalone email cc/bcc require valid comma-separated addresses.');
                }
            }
        }
        return 'mailto:' . $email . ($headers === [] ? '' : '?' . http_build_query($headers, '', '&', PHP_QUERY_RFC3986));
    }

    public function external(string $uri, string $defaultScheme = 'https'): string
    {
        if (!in_array(strtolower($defaultScheme), ['https', 'http', 'ftp', ''], true)) {
            throw new InvalidArgumentException('Unsupported Standalone external link defaultScheme.');
        }
        if (str_starts_with($uri, '//')) {
            $uri = ($defaultScheme === '' ? 'https' : $defaultScheme) . ':' . $uri;
        } elseif (!preg_match('~^[a-z][a-z0-9+.-]*:~i', $uri) && $defaultScheme !== '') {
            $uri = $defaultScheme . '://' . $uri;
        }
        return $this->safeUrl($uri);
    }

    /** @return array<string, array{0:string,1:bool,2:mixed}> */
    public static function argumentDefinitions(string $operation): array
    {
        $routing = [
            'absolute' => ['bool', false, false], 'addQueryString' => ['mixed', false, false],
            'additionalParams' => ['array', false, []], 'argumentsToBeExcludedFromQueryString' => ['array', false, []],
            'language' => ['string', false, null], 'linkAccessRestrictedPages' => ['bool', false, false],
            'noCache' => ['bool', false, false], 'pageType' => ['int', false, 0],
            'pageUid' => ['mixed', false, null], 'section' => ['string', false, ''],
        ];
        return match ($operation) {
            'page' => $routing,
            'action' => $routing + [
                'action' => ['string', false, ''], 'controller' => ['string', false, ''],
                'extensionName' => ['string', false, ''], 'pluginName' => ['string', false, ''],
                'format' => ['string', false, ''], 'arguments' => ['array', false, []],
            ],
            'external' => ['uri' => ['string', true, null], 'defaultScheme' => ['string', false, 'https']],
            'resource' => ['path' => ['string', true, null], 'extensionName' => ['string', false, ''], 'absolute' => ['bool', false, false], 'useCacheBusting' => ['bool', false, true]],
            'typolink' => ['parameter' => ['mixed', true, null], 'additionalParams' => ['string', false, ''], 'absolute' => ['bool', false, false], 'language' => ['string', false, null], 'addQueryString' => ['mixed', false, false], 'addQueryStringExclude' => ['string', false, '']],
            default => throw new InvalidArgumentException('Unknown Standalone URI operation.'),
        };
    }

    /** @param array<string,mixed> $arguments */
    private function page(array $arguments): string
    {
        $this->assertNoRequestInheritance($arguments);
        $id = $arguments['pageUid'] ?? $this->configuration['pageId'] ?? null;
        if ($id === null || $id === '' || $id === 0 || $id === '0') {
            $id = $this->configuration['pageId'] ?? null;
        }
        if (!is_string($id) && !is_int($id)) {
            throw new InvalidArgumentException('Standalone page links require pageUid or renderer.viewHelpers.pageId.');
        }
        $key = (string)$id;
        if ((int)($arguments['pageType'] ?? 0) !== 0) {
            $key .= ',' . (int)$arguments['pageType'];
        }
        $language = $arguments['language'] ?? null;
        if ($language !== null && $language !== '' && $language !== 'current') {
            $key .= '@' . $language;
        }
        $url = $this->configuration['pages'][$key] ?? null;
        if (!is_string($url)) {
            throw new InvalidArgumentException(sprintf('No Standalone page fixture for "%s"; configure renderer.viewHelpers.pages.', $key));
        }
        return $this->decorate($url, $arguments['additionalParams'] ?? [], (string)($arguments['section'] ?? ''), (bool)($arguments['absolute'] ?? false));
    }

    /** @param array<string,mixed> $arguments */
    private function action(array $arguments): string
    {
        $this->assertNoRequestInheritance($arguments);
        $key = implode('.', array_filter(array_map(static fn (string $field): string => (string)($arguments[$field] ?? ''), ['extensionName', 'pluginName', 'controller', 'action']), static fn (string $value): bool => $value !== ''));
        foreach (['pageUid', 'pageType', 'language', 'format'] as $field) {
            $value = $arguments[$field] ?? null;
            if ($value !== null && $value !== '' && $value !== 0 && $value !== '0' && $value !== 'current') {
                $key .= ';' . $field . '=' . $value;
            }
        }
        $url = $this->configuration['actions'][$key] ?? null;
        if (!is_string($url)) {
            throw new InvalidArgumentException(sprintf('No Standalone action fixture for "%s"; configure renderer.viewHelpers.actions.', $key));
        }
        $parameters = $arguments['arguments'] ?? [];
        if ($parameters !== [] && ($arguments['extensionName'] ?? '') !== '' && ($arguments['pluginName'] ?? '') !== '') {
            $namespace = 'tx_' . strtolower((string)$arguments['extensionName']) . '_' . strtolower((string)$arguments['pluginName']);
            $parameters = [$namespace => $parameters];
        }
        $parameters = array_replace_recursive($parameters, $arguments['additionalParams'] ?? []);
        return $this->decorate($url, $parameters, (string)($arguments['section'] ?? ''), (bool)($arguments['absolute'] ?? false));
    }

    /** @param array<string,mixed> $parameters */
    private function decorate(string $url, array $parameters, string $section, bool $absolute): string
    {
        $url = $this->safeUrl($url, $absolute);
        $fragment = '';
        if (str_contains($url, '#')) {
            [$url, $fragment] = explode('#', $url, 2);
        }
        if ($parameters !== []) {
            $query = http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
            if ($query !== '') {
                $url .= (str_contains($url, '?') ? '&' : '?') . $query;
            }
        }
        if ($section !== '') {
            $fragment = rawurlencode($section);
        }
        return $url . ($fragment === '' ? '' : '#' . $fragment);
    }

    /** @param array<string,mixed> $arguments */
    private function assertNoRequestInheritance(array $arguments): void
    {
        if (!in_array($arguments['addQueryString'] ?? false, [false, null, '', '0', 0, 'false'], true)) {
            throw new InvalidArgumentException('Standalone links cannot inherit request query parameters; use explicit additionalParams.');
        }
        foreach (['noCache', 'linkAccessRestrictedPages'] as $field) {
            if ($arguments[$field] ?? false) {
                throw new InvalidArgumentException(sprintf('Standalone %s requires native TYPO3; map an explicit preview destination instead.', $field));
            }
        }
    }

    private function assertUrl(string $url): void
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new InvalidArgumentException('Standalone URLs must be nonempty and cannot contain spaces, control characters or backslashes.');
        }
        $decoded = rawurldecode($url);
        if (preg_match('/[\x00-\x1f\x7f\\\\]/', $decoded)) {
            throw new InvalidArgumentException('Standalone URLs cannot encode control characters or backslashes.');
        }
        $parts = parse_url($url);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Standalone URLs cannot contain credentials or malformed authorities.');
        }
        if (isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['https', 'http', 'ftp', 'mailto', 'tel'], true)) {
            throw new InvalidArgumentException('Unsupported Standalone URL scheme.');
        }
        if (isset($parts['scheme']) && in_array(strtolower($parts['scheme']), ['https', 'http', 'ftp'], true) && empty($parts['host'])) {
            throw new InvalidArgumentException('Standalone web URLs require a host.');
        }
    }

    private function validateMappingValue(mixed $value, bool $file): void
    {
        if (is_string($value)) {
            $this->assertUrl($value);
            return;
        }
        if (!$file || !is_array($value) || !isset($value['url']) || !is_string($value['url'])) {
            throw new InvalidArgumentException('Standalone URL mappings require public URL strings or file fixtures with url.');
        }
        $this->assertUrl($value['url']);
        $variants = $value['variants'] ?? [];
        if (!is_array($variants)) {
            throw new InvalidArgumentException('Standalone file variants must map descriptors to public file fixtures.');
        }
        foreach ($variants as $variant) {
            $this->validateMappingValue($variant, true);
        }
    }
}
