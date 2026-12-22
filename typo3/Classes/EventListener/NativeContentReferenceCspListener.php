<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\EventListener;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Event\PolicyMutatedEvent;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Scope;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\SourceScheme;

/** Data resources for this dedicated document only, never the backend shell. */
#[AsEventListener(identifier: 'typo3-fractal/native-reference-csp')]
final class NativeContentReferenceCspListener
{
    /** @var \WeakMap<object, bool> */
    private \WeakMap $requests;

    public function __construct()
    {
        $this->requests = new \WeakMap();
    }

    public function remember(ServerRequestInterface $request): void
    {
        $nonce = $request->getAttribute('nonce');
        if (is_object($nonce)) {
            $this->requests[$nonce] = true;
        }
    }

    public function __invoke(PolicyMutatedEvent $event): void
    {
        $nonce = $event->request?->getAttribute('nonce');
        if ($event->scope->type !== Scope::backend()->type || !is_object($nonce) || !isset($this->requests[$nonce])) {
            return;
        }
        unset($this->requests[$nonce]);
        $policy = $event->getCurrentPolicy();
        foreach ([Directive::ImgSrc, Directive::FontSrc, Directive::MediaSrc] as $directive) {
            $policy = $policy->extend($directive, SourceScheme::data);
        }
        $event->setCurrentPolicy($policy);
    }
}
