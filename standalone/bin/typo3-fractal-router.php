<?php

declare(strict_types=1);

use Typo3Fractal\Cli\ProjectCliService;
use Typo3Fractal\Cli\ServeRequestPolicy;
use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Configuration\ProjectPath;
use Typo3Fractal\Http\PreviewHttpResponse;
use Typo3Fractal\Runtime\StandalonePreviewRuntime;
use Typo3Fractal\Preview\Document\AssetDocumentPolicy;

require getenv('TYPO3_FRACTAL_AUTOLOAD_PATH') ?: __DIR__ . '/../vendor/autoload.php';

try {
    $requestTarget = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $requestPath = parse_url($requestTarget, PHP_URL_PATH);
    $requestPath = is_string($requestPath) && $requestPath !== '' ? $requestPath : '/';
    if (in_array('..', explode('/', rawurldecode($requestPath)), true)) {
        PreviewHttpResponse::json(400, ['error' => [
            'code' => 'cli.path_traversal',
            'message' => 'The requested path is outside the declared preview route.',
        ]])->emit();
        return;
    }
    $projectRoot = getenv('TYPO3_FRACTAL_PROJECT_ROOT');
    $configurationFile = getenv('TYPO3_FRACTAL_CONFIG');
    $snapshotFile = getenv('TYPO3_FRACTAL_SNAPSHOT');
    $snapshotFingerprint = getenv('TYPO3_FRACTAL_SNAPSHOT_FINGERPRINT');
    $mode = getenv('TYPO3_FRACTAL_PREVIEW_MODE');
    $bind = getenv('TYPO3_FRACTAL_BIND');
    if (!is_string($projectRoot) || $projectRoot === ''
        || !is_string($configurationFile) || $configurationFile === ''
        || !is_string($mode) || $mode === ''
        || !is_string($bind) || $bind === ''
    ) {
        throw new RuntimeException('The trusted CLI server environment is incomplete.');
    }

    $projects = new ProjectCliService();
    $root = $projects->projectRoot($projectRoot);
    $configuration = $projects->configurationResolution(
        $root,
        $configurationFile,
        is_string($snapshotFile) && $snapshotFile !== '' ? $snapshotFile : null,
        is_string($snapshotFingerprint) && $snapshotFingerprint !== '' ? $snapshotFingerprint : null,
    )->resolved->effective;
    $projects->assertServeable($configuration, $mode, true);
    $plan = $projects->adapterPlan($root, $configuration);
    $assets = $projects->previewAssets($root, $configuration, $plan, $mode);
    $strategy = $projects->previewStrategy($mode, $bind, getenv('TYPO3_FRACTAL_PUBLIC_ORIGIN') ?: null, $configuration->previewAssetOrigin);
    $documentPolicy = $strategy->policy($assets);
    $parentOrigin = $documentPolicy->parentOrigin ?? 'http://' . $bind;
    $assetOrigins = array_values(array_unique(array_filter([$parentOrigin, $documentPolicy->previewOrigin])));
    $workbenchRejection = (new ServeRequestPolicy($parentOrigin))->rejectionCode($_SERVER);

    foreach ($assets->assets as $asset) {
        $assetPath = is_string($asset->uri) ? parse_url($asset->uri, PHP_URL_PATH) : null;
        if ($asset->localSource === null || !is_string($assetPath) || $assetPath !== $requestPath) {
            continue;
        }
        $allowedHost = false;
        foreach ($assetOrigins as $origin) {
            if ((new ServeRequestPolicy($origin))->rejectionCode($_SERVER) === null) {
                $allowedHost = true;
                break;
            }
        }
        if (!$allowedHost) {
            PreviewHttpResponse::json(403, ['error' => ['code' => 'cli.request_host_not_allowed']])->emit();
            return;
        }
        $source = $asset->localSource->absolute();
        if (!is_file($source) || is_link($source) || realpath($source) !== $source) {
            PreviewHttpResponse::json(404, ['error' => [
                'code' => 'asset.source-missing',
                'message' => 'A declared preview asset source is unavailable.',
                'assetId' => $asset->id,
            ]])->emit();
            return;
        }
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            PreviewHttpResponse::json(405, ['error' => ['code' => 'asset.method-not-allowed']], ['Allow' => 'GET, HEAD'])->emit();
            return;
        }
        $stream = fopen($source, 'rb');
        if ($stream === false) {
            throw new RuntimeException('A declared asset cannot be opened.');
        }
        $size = fstat($stream)['size'];
        $offset = 0;
        $length = $size;
        $status = 200;
        $headers = ['Accept-Ranges' => 'bytes'];
        $range = (string)($_SERVER['HTTP_RANGE'] ?? '');
        if ($method === 'GET' && $range !== '' && !isset($_SERVER['HTTP_IF_RANGE'])) {
            $valid = preg_match('/^bytes=([0-9]*)-([0-9]*)$/D', $range, $parts) === 1
                && ($parts[1] !== '' || $parts[2] !== '') && $size > 0;
            if ($valid) {
                if ($parts[1] === '') {
                    $suffix = (int)$parts[2];
                    $offset = max(0, $size - $suffix);
                    $end = $size - 1;
                    $valid = $suffix > 0;
                } else {
                    $offset = (int)$parts[1];
                    $end = $parts[2] === '' ? $size - 1 : min((int)$parts[2], $size - 1);
                    $valid = $offset < $size && $end >= $offset;
                }
            }
            if (!$valid) {
                fclose($stream);
                (new PreviewHttpResponse(416, ['Content-Range' => 'bytes */' . $size, 'Content-Length' => '0'], [], ''))->emit();
                return;
            }
            $length = $end - $offset + 1;
            $status = 206;
            $headers['Content-Range'] = sprintf('bytes %d-%d/%d', $offset, $end, $size);
        }
        $mimeType = $asset->mimeType ?? match (strtolower(pathinfo($asset->localSource->absolute(), PATHINFO_EXTENSION))) {
            'css' => 'text/css; charset=utf-8',
            'js', 'mjs' => 'text/javascript; charset=utf-8',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'svg' => 'image/svg+xml',
            'ico' => 'image/vnd.microsoft.icon',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mp3' => 'audio/mpeg',
            'ogg', 'oga' => 'audio/ogg',
            'ogv' => 'video/ogg',
            'm4a' => 'audio/mp4',
            'wav' => 'audio/wav',
            default => 'application/octet-stream',
        };
        http_response_code($status);
        foreach ([
            ...$headers,
            'Content-Type' => $mimeType,
            'Content-Length' => (string)$length,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Access-Control-Allow-Origin' => '*',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
            'Content-Security-Policy' => AssetDocumentPolicy::forAssets($assets, $assetOrigins),
        ] as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($method === 'GET' && $length > 0) {
            $output = fopen('php://output', 'wb');
            stream_copy_to_stream($stream, $output, $length, $offset);
            fclose($output);
        }
        fclose($stream);
        return;
    }
    if ($workbenchRejection !== null) {
        PreviewHttpResponse::json(403, ['error' => [
            'code' => $workbenchRejection,
            'message' => 'The request does not match the configured workbench origin.',
        ]])->emit();
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $requestPath === '/favicon.ico') {
        PreviewHttpResponse::html(204, '')->emit();
        return;
    }
    if (str_starts_with($requestPath, '/assets/') || str_starts_with($requestPath, '/__fractal/assets/')) {
        PreviewHttpResponse::json(404, ['error' => [
            'code' => 'asset.undeclared',
            'message' => 'The requested asset is not present in the resolved preview allowlist.',
        ]])->emit();
        return;
    }

    $scenarioWrites = getenv('TYPO3_FRACTAL_SERVE_SCENARIO_WRITES') === '1';
    $scenarioRoot = null;
    if ($scenarioWrites) {
        $relativeScenarioRoot = getenv('TYPO3_FRACTAL_SERVE_SCENARIO_ROOT');
        if (!is_string($relativeScenarioRoot) || $relativeScenarioRoot === '') {
            throw new RuntimeException('CLI scenario authoring requires an explicit project-relative root.');
        }
        $scenarioRoot = ProjectPath::directory($root, $relativeScenarioRoot)->absolute();
    }

    $library = null;
    $basePath = '/';
    if (preg_match('~^/libraries/([^/]+)(?:/|$)~D', $requestPath, $matches) === 1) {
        $libraryId = rawurldecode($matches[1]);
        $library = $configuration->libraries[$libraryId] ?? null;
        $basePath = '/libraries/' . rawurlencode($libraryId);
        if ($library === null) {
            PreviewHttpResponse::json(404, ['error' => [
                'code' => 'cli.library_route_unknown',
                'message' => 'The requested component library route is not configured.',
            ]])->emit();
            return;
        }
    } elseif (count($configuration->libraries) === 1) {
        $library = array_values($configuration->libraries)[0];
    } elseif ($requestPath === '/') {
        $links = array_map(
            static fn (array $route): string => sprintf(
                '<li><a href="%s">%s</a></li>',
                htmlspecialchars($route['url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars($route['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            ),
            $projects->serveRoutes($configuration),
        );
        PreviewHttpResponse::html(200, '<!doctype html><html lang="en"><meta charset="utf-8">'
            . '<title>TYPO3 Fractal libraries</title><main><h1>Component libraries</h1><ul>'
            . implode('', $links) . '</ul></main></html>')->emit();
        return;
    }

    if ($library === null) {
        PreviewHttpResponse::json(404, ['error' => [
            'code' => 'cli.route_not_found',
            'message' => 'The requested preview route is unavailable.',
        ]])->emit();
        return;
    }
    $descriptor = ComponentLibraryDescriptor::fromConfiguration($library);
    $prefix = $basePath === '/' ? '' : $basePath;
    $runtime = StandalonePreviewRuntime::fromConfiguration([
        StandalonePreviewRuntime::COMPONENTS_ROOT_ENV => $library->templatePaths[0]->absolute(),
        StandalonePreviewRuntime::UI_PATH_ENV => $basePath,
        StandalonePreviewRuntime::PREVIEW_PATH_ENV => $prefix . '/preview',
        StandalonePreviewRuntime::EXPORT_PATH_ENV => $prefix . '/export',
        StandalonePreviewRuntime::SCENARIO_PATH_ENV => $prefix . '/scenarios',
        StandalonePreviewRuntime::EXPORT_TARGET_ENV => $configuration->exportTarget->absolute(),
        StandalonePreviewRuntime::SCENARIO_WRITES_ENV => $scenarioWrites ? '1' : '0',
        StandalonePreviewRuntime::SCENARIO_ROOT_ENV => $scenarioRoot,
    ], $plan, $configuration, $assets, $strategy, $descriptor);
    $body = file_get_contents('php://input');
    $runtime->handle(
        (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        $requestTarget,
        is_string($body) ? $body : '',
        is_string($_SERVER['CONTENT_TYPE'] ?? null) ? $_SERVER['CONTENT_TYPE'] : null,
    )->emit();
} catch (DiagnosticException $exception) {
    PreviewHttpResponse::json(500, [
        'error' => [
            'code' => 'cli.runtime_preflight_failed',
            'message' => 'The trusted local workbench failed its security preflight.',
            'diagnostics' => array_map(static fn ($diagnostic): array => $diagnostic->toArray(), $exception->diagnostics()),
        ],
    ])->emit();
} catch (Throwable) {
    PreviewHttpResponse::json(500, [
        'error' => [
            'code' => 'cli_runtime_unavailable',
            'message' => 'The trusted local workbench configuration is unavailable.',
        ],
    ])->emit();
}
