<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Controller;

use DPhillips\Typo3Fractal\Content\NativeContentAccess;
use DPhillips\Typo3Fractal\Content\NativeContentComposition;
use DPhillips\Typo3Fractal\Content\NativeContentRepository;
use DPhillips\Typo3Fractal\Content\NativeContentTicket;
use DPhillips\Typo3Fractal\Content\NativeContentVisibility;
use DPhillips\Typo3Fractal\EventListener\NativeContentReferenceCspListener;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\ConsumableNonce;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Site\SiteFinder;
use Typo3Fractal\Preview\Localization\PreviewLabelCatalog;

#[AsController]
final readonly class NativeContentController
{
    public function __construct(
        private NativeContentAccess $access,
        private NativeContentRepository $records,
        private NativeContentTicket $tickets,
        private SiteFinder $sites,
        private ResponseFactoryInterface $responses,
        private UriBuilder $uriBuilder,
        private NativeContentReferenceCspListener $referenceCsp,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $user = $this->access->user();
            $id = $this->positiveId($request->getQueryParams()['id'] ?? null);
            if (!$this->access->pageAllowed($id, $user)) {
                throw new \RuntimeException();
            }
            $catalogue = $this->records->catalogue($this->sites->getSiteByPageId($id));
        } catch (\Throwable) {
            return $this->json(['error' => 'native-content.access-denied'], 403);
        }
        $german = str_starts_with(strtolower((string)($user->uc['lang'] ?? 'en')), 'de');
        $labels = new PreviewLabelCatalog($german ? 'de' : 'en', $german ? PreviewLabelCatalog::germanLabels() : []);
        $nonce = $request->getAttribute('nonce');
        $scriptNonce = $nonce instanceof ConsumableNonce ? $nonce->consumeInline(Directive::ScriptSrcElem) : '';
        $styleNonce = $nonce instanceof ConsumableNonce ? $nonce->consumeInline(Directive::StyleSrcElem) : '';
        $this->referenceCsp->remember($request);
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $data = json_encode([
            'catalogue' => $catalogue,
            'ticketUrl' => (string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal.native-ticket', ['id' => $id]),
            'labels' => $labels->all(),
            'styleNonce' => $styleNonce,
        ], JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        $html = <<<'HTML'
<!doctype html>
<html lang="{{ language }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ label:native.title }} · TYPO3 Fractal</title>
<style nonce="{{ styleNonce }}">
:root{color-scheme:light dark;--surface:#fff;--soft:#f6f8fa;--border:#d8dde3;--text:#18212b;--muted:#5d6875;--accent:#0b5f59;--danger:#b42318;font:16px/1.5 system-ui,sans-serif}
*{box-sizing:border-box}body{margin:0;color:var(--text);background:var(--soft)}a{color:var(--accent)}header,main{max-width:1360px;margin:auto;padding:24px}header{padding-bottom:0}nav{display:flex;gap:24px;align-items:center;flex-wrap:wrap}h1{font-size:28px;margin:20px 0 8px}h2{font-size:20px;margin:0 0 12px}p{max-width:78ch}small,.help{color:var(--muted)}main{display:grid;grid-template-columns:minmax(240px,320px) minmax(0,1fr);gap:24px}section{min-width:0}.controls{align-self:start;background:var(--surface);border:1px solid var(--border);padding:24px;border-radius:8px}label{display:block;font-weight:600;margin-bottom:8px}select,button{font:inherit;width:100%;min-height:44px;margin-bottom:24px;border-radius:6px;padding:8px 12px;border:1px solid var(--border);color:var(--text);background:var(--surface)}select{min-width:0;max-width:100%}button{background:var(--accent);color:#fff;cursor:pointer;border-color:var(--accent)}button:disabled{opacity:.5;cursor:default}pre{background:var(--surface);border:1px solid var(--border);padding:16px;white-space:pre-wrap;overflow-wrap:anywhere;min-height:120px;max-height:65vh;overflow:auto;border-radius:8px}code{font-size:13px}#status{min-height:48px;margin-top:0}#status[data-error="true"]{color:var(--danger)}:focus-visible{outline:3px solid var(--accent);outline-offset:3px}.frontend{display:inline-block;min-height:44px;padding:8px 0}.skip{position:absolute;left:-1000px}.skip:focus{left:16px;top:16px;background:var(--surface);padding:12px;z-index:1}[hidden]{display:none!important}
iframe{width:100%;height:65vh;min-height:360px;border:1px solid var(--border);border-radius:8px;background:#fff}details{margin-top:20px}summary{cursor:pointer;min-height:44px;padding:8px 0}
@media(prefers-color-scheme:dark){:root{--surface:#171b21;--soft:#101419;--border:#3b444f;--text:#f1f4f6;--muted:#aeb8c3;--accent:#5eead4;--danger:#ff8a80}button{color:#101419}}
@media(max-width:720px){header,main{padding:16px}main{grid-template-columns:minmax(0,1fr)}.controls{padding:16px}pre{max-height:50vh}}
</style></head><body>
<a class="skip" href="#output">{{ label:native.source }}</a>
<header><nav aria-label="TYPO3 Fractal"><a href="{{ back }}">{{ label:native.back }}</a><small>{{ label:native.boundary }}</small></nav>
<h1>{{ label:native.title }}</h1><p>{{ label:native.intro }}</p><p id="summary"></p></header>
<main><section class="controls" aria-labelledby="type-label"><label id="type-label" for="contentType">{{ label:native.type }}</label><select id="contentType"></select>
<label for="contentVariant">{{ label:native.variant }}</label><select id="contentVariant"></select><p id="coverage" class="help"></p>
<label for="contentRecord">{{ label:native.record }}</label><select id="contentRecord"></select><p id="empty" hidden>{{ label:native.empty }}</p>
<label for="composition">{{ label:native.composition }}</label><select id="composition"><option value="page">{{ label:native.composition.page }}</option><option value="record">{{ label:native.composition.record }}</option></select><p class="help">{{ label:native.compositionHelp }}</p>
<label for="visibility">{{ label:native.visibility }}</label><select id="visibility"><option value="normal">{{ label:native.visibility.normal }}</option><option value="hidden">{{ label:native.visibility.hidden }}</option><option value="scheduled">{{ label:native.visibility.scheduled }}</option><option value="hidden-scheduled">{{ label:native.visibility.hidden-scheduled }}</option></select><p class="help">{{ label:native.visibilityHelp }}</p>
<button id="inspect" type="button">{{ label:native.inspect }}</button><a class="frontend" id="frontend" target="_blank" rel="noopener noreferrer" hidden>{{ label:native.open }}</a></section>
<section id="output" tabindex="-1" aria-labelledby="reference-title"><p id="status" role="status" aria-live="polite">{{ label:native.ready }}</p><h2 id="reference-title">{{ label:native.reference }}</h2><p class="help">{{ label:native.referenceHelp }}</p><p id="referenceStatus" role="status" aria-live="polite"></p><p id="resources" class="help"></p><iframe id="reference" title="{{ label:native.reference }}" sandbox="" referrerpolicy="no-referrer" hidden></iframe><details><summary>{{ label:native.source }}</summary><h2 id="source-title">{{ label:native.source }}</h2><p class="help">{{ label:native.sourceHelp }}</p><pre><code id="source"></code></pre></details>
<details><summary>{{ label:native.renderer }}</summary><pre><code id="renderer"></code></pre></details></section></main>
<script nonce="{{ scriptNonce }}" id="native-state" type="application/json">{{ state }}</script>
<script nonce="{{ scriptNonce }}">
{{ svgScript }}
{{ referenceScript }}
{{ nativeScript }}
</script></body></html>
HTML;
        foreach ($labels->all() as $key => $value) {
            $html = str_replace('{{ label:' . $key . ' }}', $escape($value), $html);
        }
        $html = str_replace(
            ['{{ language }}', '{{ styleNonce }}', '{{ scriptNonce }}', '{{ back }}', '{{ state }}', '{{ svgScript }}', '{{ referenceScript }}', '{{ nativeScript }}'],
            [$german ? 'de' : 'en', $escape($styleNonce), $escape($scriptNonce),
                $escape((string)$this->uriBuilder->buildUriFromRoute('web_typo3_fractal', ['id' => $id])), $data,
                file_get_contents(__DIR__ . '/../../Resources/Public/JavaScript/native-content-svg.js'),
                file_get_contents(__DIR__ . '/../../Resources/Public/JavaScript/native-content-reference.js'),
                file_get_contents(__DIR__ . '/../../Resources/Public/JavaScript/native-content.js')],
            $html,
        );
        $response = $this->responses->createResponse()->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'private, no-store')->withAddedHeader('Content-Security-Policy', "frame-src 'none'");
        $response->getBody()->write($html);
        return $response;
    }

    public function catalogue(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $this->access->user();
            $id = $this->positiveId($request->getQueryParams()['id'] ?? null);
            if (!$this->access->pageAllowed($id, $this->access->user())) {
                throw new \RuntimeException();
            }
            return $this->json($this->records->catalogue($this->sites->getSiteByPageId($id)));
        } catch (\Throwable) {
            return $this->json(['error' => 'native-content.access-denied'], 403);
        }
    }

    public function ticket(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $user = $this->access->user();
            $uid = $this->positiveId($request->getQueryParams()['record'] ?? null);
            $visibility = NativeContentVisibility::validate($request->getQueryParams()['visibility'] ?? 'normal');
            $composition = NativeContentComposition::validate($request->getQueryParams()['composition'] ?? 'page');
            $record = $this->records->record($uid);
            $pageId = (int)$record['pid'];
            $site = $this->sites->getSiteByPageId($pageId);
            $language = max(0, (int)$record['sys_language_uid']);
            if (!$user->checkLanguageAccess($language)) {
                throw new \RuntimeException('native-content.language-unavailable');
            }
            $originalUri = $site->getRouter()->generateUri($pageId, ['_language' => $language]);
            $uri = $composition === 'page' ? $originalUri : $site->getRouter()->generateUri(
                $pageId,
                ['_language' => $language, 'type' => NativeContentComposition::pageType($composition)]
            );
            if ($uri->getScheme() !== $request->getUri()->getScheme()
                || $uri->getAuthority() !== $request->getUri()->getAuthority()
            ) {
                return $this->json(['error' => 'native-content.frontend-origin-mismatch'], 409);
            }
            return $this->json([
                'url' => (string)$uri,
                'ticket' => $this->tickets->issue($user, $uid, $pageId, $site->getIdentifier(), $language, $visibility, $composition),
                'visibility' => $visibility,
                'composition' => $composition,
                'originalUrl' => (string)$originalUri,
            ]);
        } catch (\Throwable) {
            return $this->json(['error' => 'native-content.record-unavailable'], 403);
        }
    }

    private function positiveId(mixed $value): int
    {
        if (!(is_int($value) || (is_string($value) && ctype_digit($value))) || (int)$value <= 0) {
            throw new \RuntimeException('native-content.invalid-id');
        }
        return (int)$value;
    }

    /** @param array<string, mixed> $payload */
    private function json(array $payload, int $status = 200): ResponseInterface
    {
        $response = $this->responses->createResponse($status)->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Cache-Control', 'private, no-store')->withHeader('X-Content-Type-Options', 'nosniff');
        $response->getBody()->write(json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        return $response;
    }
}
