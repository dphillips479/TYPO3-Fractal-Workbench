<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Content;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Crypto\HashService;

final readonly class NativeContentTicket
{
    public function __construct(private HashService $hashService) {}

    public function issue(BackendUserAuthentication $user, int $uid, int $pageId, string $site, int $language, string $visibility = 'normal', string $composition = 'page'): string
    {
        NativeContentVisibility::validate($visibility);
        NativeContentComposition::validate($composition);
        $payload = json_encode([
            'v' => 2, 'uid' => $uid, 'page' => $pageId, 'site' => $site, 'language' => $language, 'visibility' => $visibility,
            'composition' => $composition,
            'user' => (int)$user->user['uid'], 'session' => hash('sha256', $user->getSession()->getIdentifier()),
            'expires' => time() + 120,
        ], JSON_THROW_ON_ERROR);
        return $this->hashService->appendHmac(rtrim(strtr(base64_encode($payload), '+/', '-_'), '='), self::class);
    }

    /** @return array{v: int, uid: int, page: int, site: string, language: int, visibility: string, composition: string, user: int, session: string, expires: int} */
    public function verify(string $ticket, BackendUserAuthentication $user): array
    {
        try {
            if (strlen($ticket) > 4096) {
                throw new \RuntimeException();
            }
            $encoded = $this->hashService->validateAndStripHmac($ticket, self::class);
            $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);
            $data = is_string($decoded) ? json_decode($decoded, true, 16, JSON_THROW_ON_ERROR) : null;
            if (!is_array($data) || ($data['v'] ?? null) !== 2
                || !in_array($data['visibility'] ?? null, NativeContentVisibility::MODES, true)
                || !in_array($data['composition'] ?? null, ['page', 'record'], true)
                || !is_int($data['uid'] ?? null) || $data['uid'] <= 0
                || !is_int($data['page'] ?? null) || $data['page'] <= 0
                || !is_int($data['language'] ?? null) || $data['language'] < 0
                || !is_string($data['site'] ?? null)
                || !is_int($data['expires'] ?? null) || $data['expires'] < time() || $data['expires'] > time() + 120
                || ($data['user'] ?? null) !== (int)$user->user['uid']
                || !is_string($data['session'] ?? null)
                || !hash_equals(hash('sha256', $user->getSession()->getIdentifier()), $data['session'])
            ) {
                throw new \RuntimeException();
            }
            return $data;
        } catch (\Throwable $exception) {
            throw new \RuntimeException('native-content.ticket-invalid', 0, $exception);
        }
    }
}
