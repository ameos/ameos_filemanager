<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\Service;

use Ameos\AmeosFilemanager\Domain\Model\Folder;
use Ameos\AmeosFilemanager\Enum\Configuration;
use TYPO3\CMS\Core\Http\UploadedFile;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Index\MetaDataRepository;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

class UploadService
{
    /**
     * @param StorageRepository $storageRepository
     * @param UserService $userService
     * @param FileService $fileService
     * @param MetaDataRepository $metaDataRepository
     */
    public function __construct(
        private readonly StorageRepository $storageRepository,
        private readonly UserService $userService,
        private readonly FileService $fileService,
        private readonly MetaDataRepository $metaDataRepository
    ) {
    }

    /**
     * update a file in a folder
     *
     * @param Folder $folder
     * @param array<UploadedFile> $fileInfo
     * @param array $settings
     * @param bool $isNew
     * @return array
     */
    public function upload(Folder $folder, array $uploadedFiles, array $settings, bool $isNew = true): array
    {
        $storage = $this->storageRepository->getStorageObject($folder->getStorage());
        $resourceFolder = $storage->getFolder($folder->getIdentifier());
        $allowedExtensions = GeneralUtility::trimExplode(
            ',',
            strtolower((string)($settings['allowedFileExtension'] ?? '')),
            true
        );
        $deniedExtensions = ['html', 'htm', 'xhtml', 'shtml', 'js', 'mjs'];
        $error = '';
        foreach ($uploadedFiles as $uploadedFile) {
            $extension = strtolower(pathinfo((string)$uploadedFile->getClientFilename(), PATHINFO_EXTENSION));
            if (
                in_array($extension, $deniedExtensions, true)
                || (!empty($allowedExtensions) && !in_array($extension, $allowedExtensions, true))
            ) {
                $error = (string)LocalizationUtility::translate('notAllowedFileType', Configuration::EXTENSION_KEY);
                continue;
            }

            /** @var File */
            $resourceFile = $storage->addFile(
                $uploadedFile->getTemporaryFileName(),
                $resourceFolder,
                $uploadedFile->getClientFilename()
            );

            $file = $this->fileService->load((int)$resourceFile->getUid());
            $this->fileService->indexContent($file);

            if ($isNew) {
                if ($this->userService->isUserLoggedIn()) {
                    $properties['fe_user_id'] = $this->userService->getUserId();
                }
                $properties['folder_uid'] = $folder->getUid();

                $properties['owner_has_read_access'] = isset($settings['newFile']['owner_has_read_access'])
                    ? $settings['newFile']['owner_has_read_access'] : 1;

                $properties['owner_has_write_access'] = isset($settings['newFile']['owner_has_write_access'])
                    ? $settings['newFile']['owner_has_write_access'] : 1;

                $properties['fe_group_read'] = $folder->getFeGroupRead();
                $properties['fe_group_write'] = $folder->getFeGroupWrite();

                $this->metaDataRepository->update($file->getUid(), $properties);
            }
        }

        if (isset($file) && $file) {
            return [
                'success' => true,
                'file' => $file->getUid()
            ];
        } else {
            return [
                'success' => false,
                'error' => $error,
            ];
        }
    }
}
