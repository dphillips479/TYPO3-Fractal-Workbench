<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Service;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final readonly class ComponentRootResolver
{
    public const COMPONENTS_ROOT_ENVIRONMENT_VARIABLE = 'TYPO3_FRACTAL_COMPONENTS_ROOT';

    public const COMPONENTS_ROOT_SITE_SETTING = 'typo3Fractal.componentRoot';

    public const SCENARIO_WRITES_ENVIRONMENT_VARIABLE = 'TYPO3_FRACTAL_SCENARIO_WRITES';

    private const DEFAULT_COMPONENTS_ROOT = 'EXT:typo3_fractal/Resources/Private/Components';

    public function componentsRoot(?ServerRequestInterface $request = null): string
    {
        return $this->resolveResourceIdentifier(self::configuredResourceIdentifier($request));
    }

    public function resolveResourceIdentifier(string $resourceIdentifier): string
    {
        $resolved = self::isAbsolutePath($resourceIdentifier)
            ? $resourceIdentifier
            : GeneralUtility::getFileAbsFileName($resourceIdentifier);
        $canonical = $resolved !== '' ? realpath($resolved) : false;
        if (!is_string($canonical) || !is_dir($canonical) || !is_readable($canonical)) {
            throw new \RuntimeException(sprintf(
                'TYPO3 Fractal component root "%s" does not exist or is not readable.',
                $resourceIdentifier,
            ));
        }

        return $canonical;
    }

    /** @return array{path: string, allowedRoot: string} */
    public function resolveLibraryResourceIdentifier(string $resourceIdentifier): array
    {
        $path = $this->resolveResourceIdentifier($resourceIdentifier);
        // Each path came from TYPO3's already-compiled Component Collection
        // mapping. Treat that exact canonical directory as the imported library
        // boundary; never widen it to an extension, project, or filesystem root.
        $allowedRoot = $path;
        $this->assertInsideAllowedRoot($path, $allowedRoot);

        return ['path' => $path, 'allowedRoot' => $allowedRoot];
    }

    public function extensionRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    public function projectRoot(): string
    {
        $root = realpath(Environment::getProjectPath());
        if (!is_string($root) || !is_dir($root)) {
            throw new \RuntimeException('The TYPO3 project root is unavailable.');
        }

        return $root;
    }

    public function assertInsideProjectRoot(string $path): void
    {
        $this->assertInsideAllowedRoot($path, $this->projectRoot());
    }

    public function assertInsideAllowedRoot(string $path, string $allowedRoot): void
    {
        $canonical = realpath($path);
        $root = realpath($allowedRoot);
        if (!is_string($canonical) || !is_string($root)
            || ($canonical !== $root && !str_starts_with($canonical, $root . DIRECTORY_SEPARATOR))
        ) {
            throw new \RuntimeException('TYPO3 Fractal library paths must remain inside an allowed project or installed-extension root.');
        }
    }

    public function scenarioWritesEnabled(): bool
    {
        return getenv(self::SCENARIO_WRITES_ENVIRONMENT_VARIABLE) === '1';
    }

    public static function configuredResourceIdentifier(?ServerRequestInterface $request = null): string
    {
        $environmentOverride = getenv(self::COMPONENTS_ROOT_ENVIRONMENT_VARIABLE);
        if (is_string($environmentOverride) && trim($environmentOverride) !== '') {
            return trim($environmentOverride);
        }

        if ($request === null && ($GLOBALS['TYPO3_REQUEST'] ?? null) instanceof ServerRequestInterface) {
            $request = $GLOBALS['TYPO3_REQUEST'];
        }

        $site = $request?->getAttribute('site');
        if ($site instanceof Site) {
            $siteSetting = $site->getSettings()->get(self::COMPONENTS_ROOT_SITE_SETTING);
            if (is_string($siteSetting) && trim($siteSetting) !== '') {
                return trim($siteSetting);
            }
        }

        return self::DEFAULT_COMPONENTS_ROOT;
    }

    private static function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR)
            || preg_match('/^[A-Za-z]:[\\\\\/]/D', $path) === 1;
    }
}
