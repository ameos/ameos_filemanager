<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\Service;

use Doctrine\DBAL\ArrayParameterType;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

class UserService
{
    /**
     * @param ConnectionPool $connectionPool
     */
    public function __construct(private readonly ConnectionPool $connectionPool)
    {
    }

    /**
     * return user by uid
     *
     * @param int $id
     * @return array|false
     */
    public function retrieveUser(int $id): array|false
    {
        return $this->connectionPool
            ->getConnectionForTable('fe_users')
            ->select(['*'], 'fe_users', ['uid' => $id])
            ->fetchAssociative();
    }

    /**
     * Check if user is logged in
     *
     * @return bool
     */
    public function isUserLoggedIn(): bool
    {
        $context = GeneralUtility::makeInstance(Context::class);
        return (bool)$context->getPropertyFromAspect('frontend.user', 'isLoggedIn');
    }

    /**
     * return user uid
     *
     * @return ?int
     */
    public function getUserId(): ?int
    {
        if ($this->isUserLoggedIn()) {
            $context = GeneralUtility::makeInstance(Context::class);
            return (int)$context->getPropertyFromAspect('frontend.user', 'id');
        }
        return null;
    }

    /**
     * return user group id
     *
     * @return array
     */
    public function getUserGroups(): array
    {
        if ($this->isUserLoggedIn()) {
            $context = GeneralUtility::makeInstance(Context::class);
            return $context->getPropertyFromAspect('frontend.user', 'groupIds');
        }
        return [];
    }

    /**
     * Returns available usergroup for current user
     *
     * @return array
     */
    public function getAvailableUsergroups($settings): array
    {
        $usergroups = [];
        if ($this->isUserLoggedIn()) {
            $usergroups[-2] = LocalizationUtility::translate(
                'LLL:EXT:ameos_filemanager/Resources/Private/Language/locallang_db.xlf:general.any_login',
                null
            );
            $currentUserGroups = $this->getUserGroups();

            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('fe_groups');
            $queryBuilder->select('*')->from('fe_groups');
            if ($settings['authorizedGroups']) {
                $queryBuilder->where(
                    $queryBuilder->expr()->in(
                        'uid',
                        $queryBuilder->createNamedParameter(
                            GeneralUtility::trimExplode(',', $settings['authorizedGroups']),
                            ArrayParameterType::INTEGER
                        )
                    )
                );
            }
            $results = $queryBuilder->executeQuery()->fetchAllAssociative();


            foreach ($results as $index => $group) {
                if (in_array($group['uid'], $currentUserGroups)) {
                    $usergroups[(int)$group['uid']] = $group['title'];
                }
            }
        }
        return $usergroups;
    }

    /**
     * Check if user is in authorized group
     *
     * @return bool
     */
    public function editingAllowed($settings): bool
    {
        if (!isset($settings['authorizedGroups']) || $settings['authorizedGroups'] == '') {
            return true;
        } else {
            $authorizedGroups = GeneralUtility::trimExplode(',', $settings['authorizedGroups']);
            $usergroups = $this->getUserGroups();
            $availableUsergroups = array_intersect($authorizedGroups, $usergroups);
            return count($availableUsergroups) > 0;
        }
        return false;
    }
}
