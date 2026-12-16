<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\Service;

use Ameos\AmeosFilemanager\Domain\Model\File;
use Ameos\AmeosFilemanager\Domain\Model\Folder;
use Ameos\AmeosFilemanager\Domain\Repository\FolderRepository;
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
        if (!$this->canReadParentFolder($file)) {
            return false;
        }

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
        if (!$this->canReadParentFolder($file)) {
            return false;
        }

        $fileGranted = $this->checkAccess(
            (bool)$file->getNoWriteAccess(),
            (bool)$file->getOwnerHasWriteAccess(),
            (int)$file->getFeUser(),
            (string)$file->getFeGroupWrite()
        );
        if (!$fileGranted) {
            return false;
        }

        // write access on the parent folder is required, except for the owner of the file
        $parentFolder = $this->findParentFolder($file);
        return $parentFolder === null
            || $this->canWriteFolder($parentFolder)
            || ($file->getOwnerHasWriteAccess() && $this->isOwner((int)$file->getFeUser()));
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
        if (!$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn')) {
            return false;
        }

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
        if (!$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn')) {
            return false;
        }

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
        if (!$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn')) {
            return false;
        }

        return $this->checkAccess(
            (bool)$folder->getNoWriteAccess(),
            (bool)$folder->getOwnerHasWriteAccess(),
            (int)$folder->getFeUser(),
            (string)$folder->getFeGroupAddfile()
        );
    }

    /**
     * return true if the filemanager folder containing $file can be read
     * (a file outside filemanager folders only relies on its own rights)
     *
     * @param File $file
     * @return bool
     */
    private function canReadParentFolder(File $file): bool
    {
        if ((int)$file->getFolder() === 0) {
            return true;
        }

        // null when the folder does not exist or is hidden for the current user (fe_group_read)
        $parentFolder = $this->findParentFolder($file);
        return $parentFolder !== null && $this->canReadFolder($parentFolder);
    }

    /**
     * return the filemanager folder containing $file
     *
     * @param File $file
     * @return ?Folder
     */
    private function findParentFolder(File $file): ?Folder
    {
        if ((int)$file->getFolder() === 0) {
            return null;
        }

        $folder = GeneralUtility::makeInstance(FolderRepository::class)->findByUid((int)$file->getFolder());
        return $folder instanceof Folder ? $folder : null;
    }

    /**
     * return true if $ownerId is the current frontend user
     *
     * @param int $ownerId
     * @return bool
     */
    private function isOwner(int $ownerId): bool
    {
        $userId = (int)$this->context->getPropertyFromAspect('frontend.user', 'id');
        return (bool)$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn')
            && $ownerId > 0
            && $userId > 0
            && $ownerId === $userId;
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
        $userGroups = (array)$this->context->getPropertyFromAspect('frontend.user', 'groupIds');

        $isOwner = $this->isOwner($ownerId);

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
            || !empty(array_intersect($groups, $userGroups));
    }
}
