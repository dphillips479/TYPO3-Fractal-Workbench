<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Content;

use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

final readonly class NativeContentAccess
{
    public function __construct(private ModuleProvider $moduleProvider) {}

    public function user(): BackendUserAuthentication
    {
        // Core's frontend authenticator verifies the existing backend session,
        // including MFA, before this service is used. Never initialize a user here.
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!$user instanceof BackendUserAuthentication || empty($user->user['uid'])
            || (int)$user->workspace !== 0
            || !$this->moduleProvider->accessGranted('web_typo3_fractal', $user)
            || !$user->check('tables_select', 'tt_content')
        ) {
            throw new \RuntimeException('native-content.access-denied');
        }
        return $user;
    }

    public function pageAllowed(int $pageId, BackendUserAuthentication $user): bool
    {
        $page = BackendUtility::getRecord('pages', $pageId);
        return is_array($page) && $user->doesUserHaveAccess($page, 1) && (bool)$user->isInWebMount($page);
    }
}
