<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use InvalidArgumentException;
use Typo3Fractal\Adapter\Provider\AuditDescriptor;
use Typo3Fractal\Adapter\Provider\ScenarioAuditAdapterInterface;

final readonly class AuditAdapterRegistration
{
    public string $adapterId;
    public AuditDescriptor $auditDescriptor;
    public ?string $remoteOrigin;

    public function __construct(
        public ScenarioAuditAdapterInterface $adapter,
        public string $kind,
        public string $transport = 'local',
        ?string $remoteOrigin = null,
    ) {
        if (!in_array($kind, AuditKind::all(), true) || !in_array($transport, ['local', 'remote'], true)) {
            throw new InvalidArgumentException('Audit registration kind or transport is invalid.');
        }
        if ($transport === 'local' && $remoteOrigin !== null) {
            throw new InvalidArgumentException('Local audit adapters cannot declare a remote origin.');
        }
        if ($transport === 'remote') {
            $parts = is_string($remoteOrigin) ? parse_url($remoteOrigin) : false;
            if (!is_array($parts)
                || ($parts['scheme'] ?? null) !== 'https'
                || !is_string($parts['host'] ?? null)
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
                || (($parts['path'] ?? '') !== '' && ($parts['path'] ?? '') !== '/')
            ) {
                throw new InvalidArgumentException('Remote audit adapters require a credential-free HTTPS origin.');
            }
            $remoteOrigin = 'https://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
        }
        $this->auditDescriptor = $adapter->descriptor();
        $this->adapterId = $this->auditDescriptor->id;
        $this->remoteOrigin = $remoteOrigin;
    }

    public function id(): string
    {
        return $this->adapterId;
    }
}
