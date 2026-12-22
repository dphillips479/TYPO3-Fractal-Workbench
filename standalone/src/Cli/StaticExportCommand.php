<?php

declare(strict_types=1);

namespace Typo3Fractal\Cli;

use Closure;
use JsonException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Typo3Fractal\Export\StaticComponentExporter;
use Typo3Fractal\Export\ExportOptions;
use Typo3Fractal\Export\ExportProfile;
use Typo3Fractal\Export\ExportBundleVerifier;
use Typo3Fractal\Component\ComponentDiscovery;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
use Typo3Fractal\Preview\ComponentPreviewFactory;
use Typo3Fractal\Preview\ComponentPreviewRequest;
use Typo3Fractal\Preview\ComponentPreviewRenderer;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

final class StaticExportCommand
{
    /**
     * @param resource|null $stdout
     * @param resource|null $stderr
     * @param Closure(list<string>, string): array|null $exportContributionResolver
     */
    public function __construct(
        private mixed $stdout = null,
        private mixed $stderr = null,
        private ?ComponentPreviewRenderer $renderer = null,
        private ?Closure $exportContributionResolver = null,
    ) {
        $this->stdout ??= fopen('php://stdout', 'wb');
        $this->stderr ??= fopen('php://stderr', 'wb');
    }

    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        try {
            $options = $this->parseArguments(array_slice($argv, 1));
            if ($options['help']) {
                $this->write($this->stdout, $this->usage());

                return 0;
            }

            if ($options['verifyDirectory'] !== null) {
                $manifest = (new ExportBundleVerifier())->verify($options['verifyDirectory']);
                $this->writeJson([
                    'valid' => true,
                    'schemaVersion' => $manifest['schemaVersion'],
                    'profile' => $manifest['profile'],
                    'bundleDigest' => $manifest['bundleDigest'],
                    'files' => count($manifest['files']),
                ]);

                return 0;
            }

            $componentsRoot = $this->requiredPath($options['componentsRoot'], 'components root');
            $targetDirectory = $this->requiredPath($options['targetDirectory'], 'target directory');
            if ($this->renderer === null) {
                (new ComponentDiscovery())->discoverTolerantly($componentsRoot)->requireSuccess();
            }

            $renderer = $this->renderer ?? (new ComponentPreviewFactory())->forComponentsRoot($componentsRoot);
            $exporter = new StaticComponentExporter($renderer, includeScripts: $options['includeScripts']);
            $requests = $this->requests($options['componentIdentifiers'], $options['requestFiles']);

            if ($options['profile'] === null) {
                $result = $requests === []
                    ? $exporter->exportAll($targetDirectory)
                    : $exporter->exportRequests($targetDirectory, $requests);
            } else {
                $profile = ExportProfile::tryFrom($options['profile']);
                if (!$profile instanceof ExportProfile) {
                    throw new CliException('Option "--profile" must be rendered, review, or source.');
                }
                try {
                    $exportOptions = new ExportOptions(
                        profile: $profile,
                        replaceExisting: $options['replaceExisting'],
                        toolVersion: $options['toolVersion'],
                        configurationDigest: $options['configurationDigest'],
                    );
                } catch (InvalidArgumentException $exception) {
                    throw new CliException($exception->getMessage(), 0, $exception);
                }
                $requests = $requests !== [] ? $requests : array_map(
                    static fn ($component): ComponentPreviewRequest => new ComponentPreviewRequest($component->identifier),
                    $renderer->components(),
                );
                $contributions = $this->exportContributionResolver === null ? [] : ($this->exportContributionResolver)(
                    array_map(static fn (ComponentPreviewRequest $request): string => $request->componentIdentifier, $requests),
                    $profile->value,
                );
                $result = $exporter->exportProfileRequests($targetDirectory, $exportOptions, $requests, $contributions);
            }

            $this->writeJson($result->toArray());

            return 0;
        } catch (CliException $exception) {
            $this->write($this->stderr, PublicDiagnosticText::redact($exception->getMessage()) . "\n\n" . $this->usage());

            return 2;
        } catch (DiagnosticException $exception) {
            $this->writeDiagnostics($exception->diagnostics());

            return 1;
        } catch (Throwable) {
            $this->write($this->stderr, "Static export failed.\n");

            return 1;
        }
    }

    /**
     * @param list<string> $arguments
     * @return array{
     *     componentsRoot: string|null,
     *     targetDirectory: string|null,
     *     componentIdentifiers: list<string>,
     *     requestFiles: list<string>,
     *     help: bool,
     *     profile: string|null,
     *     replaceExisting: bool,
     *     toolVersion: string,
     *     configurationDigest: string,
     *     verifyDirectory: string|null,
     *     includeScripts: bool
     * }
     */
    private function parseArguments(array $arguments): array
    {
        $options = [
            'componentsRoot' => null,
            'targetDirectory' => null,
            'componentIdentifiers' => [],
            'requestFiles' => [],
            'help' => false,
            'profile' => null,
            'replaceExisting' => false,
            'toolVersion' => 'dev',
            'configurationDigest' => ExportOptions::EMPTY_CONFIGURATION_DIGEST,
            'verifyDirectory' => null,
            'includeScripts' => false,
        ];

        for ($index = 0; $index < count($arguments); $index++) {
            $argument = $arguments[$index];
            if ($argument === '--help' || $argument === '-h') {
                $options['help'] = true;
                continue;
            }
            if ($argument === '--replace-existing') {
                $options['replaceExisting'] = true;
                continue;
            }
            if ($argument === '--include-scripts') {
                $options['includeScripts'] = true;
                continue;
            }

            [$name, $value] = $this->option($argument, $arguments, $index);
            if ($name === '--components-root') {
                $options['componentsRoot'] = $value;
                continue;
            }
            if ($name === '--target') {
                $options['targetDirectory'] = $value;
                continue;
            }
            if ($name === '--component') {
                $options['componentIdentifiers'][] = $value;
                continue;
            }
            if ($name === '--request') {
                $options['requestFiles'][] = $value;
                continue;
            }
            if ($name === '--profile') {
                $options['profile'] = $value;
                continue;
            }
            if ($name === '--tool-version') {
                $options['toolVersion'] = $value;
                continue;
            }
            if ($name === '--configuration-digest') {
                $options['configurationDigest'] = $value;
                continue;
            }
            if ($name === '--verify') {
                $options['verifyDirectory'] = $value;
                continue;
            }

            throw new CliException(sprintf('Unknown option "%s".', $name));
        }

        if ($options['profile'] === null && $options['replaceExisting']) {
            throw new CliException('Option "--replace-existing" requires an explicit manifest-v2 --profile.');
        }

        return $options;
    }

    /**
     * @param list<string> $arguments
     * @return array{string, string}
     */
    private function option(string $argument, array $arguments, int &$index): array
    {
        if (!str_starts_with($argument, '--')) {
            throw new CliException(sprintf('Unexpected argument "%s".', $argument));
        }

        if (str_contains($argument, '=')) {
            [$name, $value] = explode('=', $argument, 2);
        } else {
            $name = $argument;
            $value = $arguments[$index + 1] ?? null;
            if (!is_string($value) || str_starts_with($value, '--')) {
                throw new CliException(sprintf('Option "%s" requires a value.', $name));
            }
            $index++;
        }

        if ($value === '') {
            throw new CliException(sprintf('Option "%s" requires a non-empty value.', $name));
        }

        return [$name, $value];
    }

    private function requiredPath(?string $path, string $label): string
    {
        if (!is_string($path) || trim($path) === '') {
            throw new CliException(sprintf('The static export %s is required.', $label));
        }

        return $path;
    }

    /**
     * @param list<string> $componentIdentifiers
     * @param list<string> $requestFiles
     * @return list<ComponentPreviewRequest>
     */
    private function requests(array $componentIdentifiers, array $requestFiles): array
    {
        $requests = [];
        foreach ($componentIdentifiers as $componentIdentifier) {
            $requests[] = new ComponentPreviewRequest($componentIdentifier);
        }
        foreach ($requestFiles as $requestFile) {
            array_push($requests, ...$this->requestsFromFile($requestFile));
        }

        return $requests;
    }

    /**
     * @return list<ComponentPreviewRequest>
     */
    private function requestsFromFile(string $requestFile): array
    {
        $contents = file_get_contents($requestFile);
        if (!is_string($contents)) {
            throw new CliException(sprintf('Could not read static export request file "%s".', $requestFile));
        }

        try {
            $payload = json_decode($contents, false, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new CliException(sprintf('Static export request file "%s" does not contain valid JSON.', $requestFile), 0, $exception);
        }

        if (!is_array($payload) && !$payload instanceof \stdClass) {
            throw new CliException(sprintf('Static export request file "%s" must contain a JSON object or array.', $requestFile));
        }

        $requestPayloads = $payload instanceof \stdClass ? ($payload->requests ?? $payload) : $payload;
        if ($requestPayloads instanceof \stdClass) {
            $requestPayloads = [$requestPayloads];
        }
        if (!is_array($requestPayloads)) {
            throw new CliException(sprintf('Static export request file "%s" has an invalid requests payload.', $requestFile));
        }

        if (!array_is_list($requestPayloads)) {
            $requestPayloads = [$requestPayloads];
        }

        $requests = [];
        foreach ($requestPayloads as $requestPayload) {
            if (!$requestPayload instanceof \stdClass) {
                throw new CliException(sprintf('Static export request file "%s" contains an invalid request entry.', $requestFile));
            }

            $requests[] = ComponentPreviewRequest::fromJson(json_encode($requestPayload, JSON_THROW_ON_ERROR));
        }

        return $requests;
    }

    /**
     * @param resource $stream
     */
    private function write(mixed $stream, string $message): void
    {
        fwrite($stream, $message);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function writeJson(array $payload): void
    {
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->write($this->stdout, $json . "\n");
    }

    /**
     * @param non-empty-list<Diagnostic> $diagnostics
     */
    private function writeDiagnostics(array $diagnostics): void
    {
        $json = json_encode([
            'diagnostics' => array_map(
                static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(),
                $diagnostics,
            ),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->write($this->stderr, $json . "\n");
    }

    private function usage(): string
    {
        return <<<'TXT'
Usage:
  dphillips-export --components-root <path> --target <directory> [--profile rendered|review|source] [--replace-existing] [--component <identifier> ...] [--request <json-file> ...]
  dphillips-export --verify <manifest-v2-directory>

Options:
  --components-root  Directory containing Fluid component templates.
  --target           Directory where the static export should be written.
  --component        Export one component with default context. Repeatable.
  --request          Export request JSON file using the preview request shape. Repeatable.
  --include-scripts  Include declared executable assets in exported HTML (off by default).
  --profile          Select manifest-v2 rendered, review, or source output. Omit for manifest v1.
  --replace-existing Atomically replace a non-empty target; valid only with --profile.
  --tool-version     Stable producer version recorded in manifest v2 (default: dev).
  --configuration-digest
                     Lowercase sha256:<hex> effective-configuration digest for manifest v2.
  --verify           Read-only verification of a promoted manifest-v2 bundle.
  --help, -h         Show this help text.

TXT;
    }
}

final class CliException extends RuntimeException {}
