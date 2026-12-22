<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Content;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

final readonly class NativeContentRepository
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
        private NativeContentAccess $access,
        private NativeContentInventory $inventory,
    ) {}

    /** @return array<string, mixed> */
    public function record(int $uid): array
    {
        $user = $this->access->user();
        $query = $this->connectionPool->getQueryBuilderForTable('tt_content');
        // Hidden/scheduled records may be inspected by authorized editors. The
        // real frontend decides visibility; this does not force them to render.
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $record = $query->select('*')->from('tt_content')->where(
            $query->expr()->eq('uid', $query->createNamedParameter($uid, Connection::PARAM_INT)),
            $query->expr()->eq('t3ver_wsid', $query->createNamedParameter(0, Connection::PARAM_INT)),
        )->executeQuery()->fetchAssociative();
        if (!is_array($record) || !$this->access->pageAllowed((int)$record['pid'], $user)
            || !$user->checkLanguageAccess((int)$record['sys_language_uid'])
        ) {
            throw new \RuntimeException('native-content.record-unavailable');
        }
        return $record;
    }

    /** @return array<string, mixed> */
    public function catalogue(Site $site): array
    {
        $user = $this->access->user();
        $query = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $columns = ['uid', 'pid', 'CType', 'header', 'sys_language_uid', 'hidden', 'starttime', 'endtime'];
        // list_type was removed from fresh Core 14 schemas, while upgraded
        // installations can still contain meaningful legacy plugin values.
        if (array_key_exists('list_type', $this->connectionPool->getConnectionForTable('tt_content')
            ->createSchemaManager()->listTableColumns('tt_content'))) {
            $columns[] = 'list_type';
        }
        $result = $query->select(...$columns)
            ->from('tt_content')->where(
                $query->expr()->eq('t3ver_wsid', $query->createNamedParameter(0, Connection::PARAM_INT)),
            )->orderBy('pid')->addOrderBy('sorting')->addOrderBy('uid')->executeQuery();
        $pages = [];
        $records = [];
        while ($record = $result->fetchAssociative()) {
            $pageId = (int)$record['pid'];
            if (!array_key_exists($pageId, $pages)) {
                try {
                    $pages[$pageId] = $this->siteFinder->getSiteByPageId($pageId)->getIdentifier() === $site->getIdentifier()
                        && $this->access->pageAllowed($pageId, $user);
                } catch (\Throwable) {
                    $pages[$pageId] = false;
                }
            }
            if (!$pages[$pageId] || !$user->checkLanguageAccess((int)$record['sys_language_uid'])) {
                continue;
            }
            $records[] = $record;
        }
        return $this->inventory->compile($GLOBALS['TCA']['tt_content'] ?? [], $records, time())
            + ['site' => $site->getIdentifier()];
    }
}
