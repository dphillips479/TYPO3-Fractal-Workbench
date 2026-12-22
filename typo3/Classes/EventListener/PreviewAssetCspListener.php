<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\EventListener;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Event\PolicyMutatedEvent;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Scope;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\SourceCollection;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\SourceKeyword;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use Typo3Fractal\Preview\Document\PreviewDocumentPolicy;

#[AsEventListener(identifier: 'typo3-fractal/preview-asset-csp')]
final class PreviewAssetCspListener
{
    /** @var \WeakMap<object, array{base: string, origins: list<string>}> */
    private \WeakMap $grants;

    public function __construct()
    {
        $this->grants = new \WeakMap();
    }

    /** @param list<string> $allowedOrigins */
    public function remember(ServerRequestInterface $request, PreviewDocumentPolicy $policy, array $allowedOrigins): void
    {
        $nonce = $request->getAttribute('nonce');
        if (!is_object($nonce) || $policy->mode !== 'interactive' || $policy->previewOrigin === null) {
            return;
        }
        // Only the already authorized module view records a grant. A fresh
        // request's nonce cannot consume another request's configuration.
        $this->grants[$nonce] = [
            'base' => $policy->previewOrigin,
            'origins' => array_values(array_unique([$policy->previewOrigin, ...$allowedOrigins])),
        ];
    }

    public function __invoke(PolicyMutatedEvent $event): void
    {
        $nonce = $event->request?->getAttribute('nonce');
        if ($event->scope->type !== Scope::backend()->type || !is_object($nonce) || !isset($this->grants[$nonce])) {
            return;
        }
        $grant = $this->grants[$nonce];
        unset($this->grants[$nonce]);
        $sources = array_map(static fn(string $origin): UriValue => new UriValue($origin), $grant['origins']);
        $policy = $event->getCurrentPolicy();
        foreach ([Directive::ScriptSrc, Directive::ScriptSrcElem, Directive::StyleSrc, Directive::StyleSrcElem,
            Directive::FontSrc, Directive::ImgSrc, Directive::MediaSrc] as $directive
        ) {
            $policy = $policy->extend($directive, ...$sources);
        }
        $baseSources = ($policy->get(Directive::BaseUri) ?? new SourceCollection())
            ->without(SourceKeyword::none)->with(new UriValue($grant['base']));
        $event->setCurrentPolicy($policy->set(Directive::BaseUri, $baseSources));
    }
}
