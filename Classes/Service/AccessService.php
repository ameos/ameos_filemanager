<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\Service;

use Ameos\AmeosFilemanager\Domain\Model\File;
use Ameos\AmeosFilemanager\Domain\Model\Folder;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class AccessService
{
    /**
     * @var Context
     */
    private Context $context;

    /**
     * construct
     */
    public function __construct()
    {
        $this->context = GeneralUtility::makeInstance(Context::class);
    }

    /**
     * return true if $user can read $file
     *
     * @param File $file
     * @return bool
     */
    public function canReadFile(File $file): bool
    {
        return $this->checkAccess(
            (bool)$file->getNoReadAccess(),
            (bool)$file->getOwnerHasReadAccess(),
            (int)$file->getFeUser(),
            (string)$file->getFeGroupRead()
        );
    }

    /**
     * return true if $user can write $file
     *
     * @param File $file
     * @return bool
     */
    public function canWriteFile(File $file): bool
    {
        return $this->checkAccess(
            (bool)$file->getNoWriteAccess(),
            (bool)$file->getOwnerHasWriteAccess(),
            (int)$file->getFeUser(),
            (string)$file->getFeGroupWrite()
        );
    }

    /**
     * return true if $user can read $folder
     *
     * @param Folder $folder
     * @return bool
     */
    public function canReadFolder(Folder $folder): bool
    {
        return $this->checkAccess(
            (bool)$folder->getNoReadAccess(),
            (bool)$folder->getOwnerHasReadAccess(),
            (int)$folder->getFeUser(),
            (string)$folder->getFeGroupRead()
        );
    }

    /**
     * return true if $user can write $folder
     *
     * @param Folder $folder
     * @return bool
     */
    public function canWriteFolder(Folder $folder): bool
    {
        return $this->checkAccess(
            (bool)$folder->getNoWriteAccess(),
            (bool)$folder->getOwnerHasWriteAccess(),
            (int)$folder->getFeUser(),
            (string)$folder->getFeGroupWrite()
        );
    }

    /**
     * return true if $user can add folder in $folder
     *
     * @param Folder $folder
     * @return bool
     */
    public function canAddFolder(Folder $folder): bool
    {
        return $this->checkAccess(
            (bool)$folder->getNoWriteAccess(),
            (bool)$folder->getOwnerHasWriteAccess(),
            (int)$folder->getFeUser(),
            (string)$folder->getFeGroupAddfolder()
        );
    }

    /**
     * return true if $user can add file in $folder
     *
     * @param Folder $folder
     * @return bool
     */
    public function canAddFile(Folder $folder): bool
    {
        return $this->checkAccess(
            (bool)$folder->getNoWriteAccess(),
            (bool)$folder->getOwnerHasWriteAccess(),
            (int)$folder->getFeUser(),
            (string)$folder->getFeGroupAddfile()
        );
    }

    /**
     * common access check
     *
     * @param bool $ownerOnly record restricted to its owner (no_read_access / no_write_access)
     * @param bool $ownerHasAccess owner_has_read_access / owner_has_write_access
     * @param int $ownerId fe_user_id of the record
     * @param string $groupList comma separated list of fe_groups (empty = everyone)
     * @return bool
     */
    private function checkAccess(bool $ownerOnly, bool $ownerHasAccess, int $ownerId, string $groupList): bool
    {
        $isLoggedIn = (bool)$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn');
        $userGroups = (array)$this->context->getPropertyFromAspect('frontend.user', 'groupIds');
        $userId = (int)$this->context->getPropertyFromAspect('frontend.user', 'id');

        $isOwner = $isLoggedIn && $ownerId > 0 && $userId > 0 && $ownerId === $userId;

        if ($ownerOnly) {
            // access only for owner : everybody else is denied, whatever the group configuration
            return $isOwner;
        }

        // access for owner
        if ($isOwner && $ownerHasAccess) {
            return true;
        }

        // access for user's group (empty list = no group restriction)
        $groups = $groupList !== '' ? array_map('intval', explode(',', $groupList)) : [];

        return empty($groups)
            || ($isLoggedIn && in_array(-1, $groups, true))
            || (!$isLoggedIn && in_array(-2, $groups, true))
            || !empty(array_intersect($groups, $userGroups));
    }
}
