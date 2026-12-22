<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Middleware;

use DPhillips\Typo3Fractal\Content\NativeContentAccess;
use DPhillips\Typo3Fractal\Content\NativeContentCapture;
use DPhillips\Typo3Fractal\Content\NativeContentComposition;
use DPhillips\Typo3Fractal\Content\NativeContentReference;
use DPhillips\Typo3Fractal\Content\NativeContentRepository;
use DPhillips\Typo3Fractal\Content\NativeContentResponse;
use DPhillips\Typo3Fractal\Content\NativeContentTicket;
use DPhillips\Typo3Fractal\Content\NativeContentVisibility;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\ImmediateResponseException;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Frontend\Cache\CacheInstruction;

final readonly class NativeContentPreviewMiddleware implements MiddlewareInterface
{
    public function __construct(
        private NativeContentAccess $access,
        private NativeContentTicket $tickets,
        private NativeContentRepository $records,
        private ResponseFactoryInterface $responses,
        private NativeContentVisibility $visibility,
        private NativeContentReference $references,
        private LogManager $logs,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $ticket = $request->getHeaderLine('X-Fractal-Native-Preview');
        if ($ticket === '') {
            return $handler->handle($request);
        }
        try {
            $user = $this->access->user();
            $data = $this->tickets->verify($ticket, $user);
            // Do not combine a signed mode with Core's independent query-driven
            // date/group/admin-panel simulation. Query parameters cannot change
            // the capabilities authorized by this ticket.
            foreach (array_keys($request->getQueryParams()) as $name) {
                if (str_starts_with((string)$name, 'ADMCMD_') || $name === 'TSFE_ADMIN_PANEL') {
                    throw new \RuntimeException();
                }
            }
            $site = $request->getAttribute('site');
            $routing = $request->getAttribute('routing');
            $language = $request->getAttribute('language');
            if ($request->getMethod() !== 'GET' || !$site instanceof Site
                || !$routing instanceof PageArguments || !$language instanceof SiteLanguage
                || $site->getIdentifier() !== $data['site']
                || $routing->getPageId() !== $data['page']
                || $routing->getPageType() !== (string)NativeContentComposition::pageType($data['composition'])
                || $language->getLanguageId() !== $data['language']
                || !$this->access->pageAllowed($data['page'], $user)
                || !$user->checkLanguageAccess($data['language'])
            ) {
                throw new \RuntimeException();
            }
            $record = $this->records->record($data['uid']);
            if ((int)$record['pid'] !== $data['page']
                || !in_array((int)$record['sys_language_uid'], [-1, $data['language']], true)
            ) {
                throw new \RuntimeException();
            }
        } catch (\Throwable) {
            return $this->json(['error' => 'native-content.access-denied'], 403);
        }
        $cache = $request->getAttribute('frontend.cache.instruction', new CacheInstruction());
        $cache->disableCache('EXT:typo3_fractal: authorized native content observation.');
        $capture = new NativeContentCapture($data['uid'], $data['composition']);
        try {
            $response = $this->visibility->run($data['visibility'], fn(): ResponseInterface
                => $handler->handle($request->withAttribute('frontend.cache.instruction', $cache)
                    ->withAttribute(NativeContentCapture::ATTRIBUTE, $capture)));
        } catch (ImmediateResponseException $exception) {
            // Includes PropagateResponseException raised outside Core's inner
            // propagation boundary. Preserve its outcome without forwarding its
            // Location, body, cookies or other domain response headers.
            $response = $exception->getResponse();
            return $this->json(NativeContentResponse::failure(
                $response->getStatusCode(),
                $response->getHeaderLine('Content-Type')
            ) ?? NativeContentResponse::failure(
                $response->getStatusCode(),
                $response->getHeaderLine('Content-Type'),
                'early-response'
            ), 422);
        } catch (\Throwable $exception) {
            $this->logs->getLogger(self::class)->error('Native frontend rendering failed.', [
                'exceptionClass' => $exception::class, 'exceptionCode' => $exception->getCode(),
            ]);
            return $this->json(NativeContentResponse::failure(500, 'unknown', 'render-error'), 422);
        }
        $failure = NativeContentResponse::failure($response->getStatusCode(), $response->getHeaderLine('Content-Type'));
        if ($failure !== null) {
            return $this->json($failure, 422);
        }
        try {
            $reference = $this->references->prepare((string)$response->getBody());
        } catch (\Throwable) {
            return $this->json(NativeContentResponse::failure(200, 'text/html', 'reference-unavailable'), 422);
        }
        $diagnostics = $capture->fragments === [] ? ['native-content.record-not-observed'] : [];
        if ($capture->fragments !== [] && implode('', $capture->fragments) === '') {
            $diagnostics[] = 'native-content.empty-output';
        }
        if (($capture->renderer['configured'] ?? null) === false) {
            $diagnostics[] = 'native-content.renderer-not-configured';
        }
        return $this->json([
            'recordId' => $data['uid'], 'pageId' => $data['page'], 'language' => $data['language'],
            'document' => (string)$response->getBody(), 'documentUrl' => (string)$request->getUri(),
            'fragments' => $capture->fragments, 'fragmentStage' => 'content-object-before-page-processing',
            'renderer' => $capture->renderer,
            'visibility' => ['mode' => $data['visibility'], 'scope' => 'page-request', 'hiddenPagesExpanded' => false,
                'deletedRecords' => false, 'frontendGroupsSimulated' => false],
            'visualStage' => 'final-page-response',
            'composition' => ['mode' => $data['composition'], 'originalPageComposition' => $data['composition'] === 'page'],
            'reference' => $reference,
            'diagnostics' => $diagnostics,
            'portability' => ['selfContained' => false, 'runtimeRequired' => ['typo3']],
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function json(array $payload, int $status = 200): ResponseInterface
    {
        $response = $this->responses->createResponse($status)->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Cache-Control', 'private, no-store')->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Fractal-Native-Capture', '2')
            ->withHeader('Vary', 'Cookie, X-Fractal-Native-Preview');
        $response->getBody()->write(json_encode($payload, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        return $response;
    }
}
