<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\Service;

use Ameos\AmeosFilemanager\Enum\Configuration;

class MassActionService
{
    /**
     * construct
     * @param FileService $fileService
     * @param FolderService $folderService
     * @param AccessService $accessService
     */
    public function __construct(
        private readonly FileService $fileService,
        private readonly FolderService $folderService,
        private readonly AccessService $accessService
    ) {
    }

    /**
     * return true if current user is allowed to run $action on selected folders and files
     *
     * @param string $action
     * @param array $folders
     * @param array $files
     * @param ?int $targetFolderId
     * @param array $settings
     * @return bool
     */
    public function isAllowed(string $action, array $folders, array $files, ?int $targetFolderId, array $settings): bool
    {
        $targetFolder = null;
        if ($action !== 'remove') {
            $targetFolder = $targetFolderId ? $this->folderService->load($targetFolderId) : null;
            if ($targetFolder === null || !$this->folderService->isInRootFolder($targetFolder, $settings)) {
                return false;
            }
        }

        foreach ($folders as $folderId) {
            $folder = $this->folderService->load((int)$folderId);
            if (
                !$this->folderService->isInRootFolder($folder, $settings)
                || $folder->getUid() === (int)$settings[Configuration::SETTINGS_STARTFOLDER]
                || !$this->accessService->canWriteFolder($folder)
            ) {
                return false;
            }
            if ($targetFolder !== null && !$this->accessService->canAddFolder($targetFolder)) {
                return false;
            }
        }

        foreach ($files as $fileId) {
            $file = $this->fileService->load((int)$fileId);
            if (
                !$this->folderService->isFileInRootFolder($file, $settings)
                || !$this->accessService->canWriteFile($file)
            ) {
                return false;
            }
            if ($action !== 'copy') {
                $sourceFolder = $this->folderService->load((int)$file->getFolder());
                if ($sourceFolder === null || !$this->accessService->canWriteFolder($sourceFolder)) {
                    return false;
                }
            }
            if ($targetFolder !== null && !$this->accessService->canAddFile($targetFolder)) {
                return false;
            }
        }

        return true;
    }

    /**
     * move action
     *
     * @param array $folders
     * @param array $files
     * @param ?int $targetFolderId
     * @return void
     */
    public function move(array $folders, array $files, ?int $targetFolderId): void
    {
        $targetFolder = $this->folderService->load($targetFolderId);
        foreach ($folders as $folderId) {
            $folder = $this->folderService->load((int)$folderId);
            $this->folderService->move($folder, $targetFolder);
        }
        foreach ($files as $fileId) {
            $file = $this->fileService->load((int)$fileId);
            $this->fileService->move($file, $targetFolder);
        }
    }

    /**
     * copy action
     *
     * @param array $folders
     * @param array $files
     * @param ?int $targetFolderId
     * @return void
     */
    public function copy(array $folders, array $files, ?int $targetFolderId): void
    {
        $targetFolder = $this->folderService->load($targetFolderId);

        foreach ($folders as $folderId) {
            $folder = $this->folderService->load((int)$folderId);
            $this->folderService->copy($folder, $targetFolder);
        }

        foreach ($files as $fileId) {
            $file = $this->fileService->load((int)$fileId);
            $this->fileService->copy($file, $targetFolder);
        }
    }

    /**
     * remove action
     *
     * @param array $folders
     * @param array $files
     * @return void
     */
    public function remove(array $folders, array $files): void
    {
        foreach ($folders as $folderId) {
            $folder = $this->folderService->load((int)$folderId);
            $this->folderService->remove($folder);
        }

        foreach ($files as $fileId) {
            $file = $this->fileService->load((int)$fileId);
            $this->fileService->remove($file);
        }
    }
}
