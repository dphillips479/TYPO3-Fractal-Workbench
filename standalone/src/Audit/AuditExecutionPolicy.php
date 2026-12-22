<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use InvalidArgumentException;

final readonly class AuditExecutionPolicy
{
    /** @var list<string> */
    public array $allowedRemoteOrigins;

    /** @param list<string> $allowedRemoteOrigins */
    public function __construct(
        public bool $remoteEnabled = false,
        public bool $privatePreviewRemoteEnabled = false,
        array $allowedRemoteOrigins = [],
    ) {
        if ($privatePreviewRemoteEnabled && !$remoteEnabled) {
            throw new InvalidArgumentException('Private remote auditing requires remote auditing to be enabled.');
        }
        if (!$remoteEnabled && $allowedRemoteOrigins !== []) {
            throw new InvalidArgumentException('Remote origins require remote auditing to be enabled.');
        }
        $origins = [];
        foreach ($allowedRemoteOrigins as $origin) {
            $parts = is_string($origin) ? parse_url($origin) : false;
            if (!is_array($parts)
                || ($parts['scheme'] ?? null) !== 'https'
                || !is_string($parts['host'] ?? null)
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
                || (($parts['path'] ?? '') !== '' && ($parts['path'] ?? '') !== '/')
            ) {
                throw new InvalidArgumentException('Audit policy origins must be credential-free HTTPS origins.');
            }
            $normalized = 'https://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
            if (isset($origins[$normalized])) {
                throw new InvalidArgumentException('Audit policy origins must be unique.');
            }
            $origins[$normalized] = true;
        }
        $normalizedOrigins = array_keys($origins);
        sort($normalizedOrigins, SORT_STRING);
        $this->allowedRemoteOrigins = $normalizedOrigins;
    }

    public function permits(AuditAdapterRegistration $registration, AuditTarget $target): bool
    {
        if ($registration->transport === 'local') {
            return true;
        }
        return $this->remoteEnabled
            && in_array($registration->remoteOrigin, $this->allowedRemoteOrigins, true)
            && ($target->visibility === 'public' || $this->privatePreviewRemoteEnabled);
    }
}
