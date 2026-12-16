<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\Service;

use Ameos\AmeosFilemanager\Domain\Model\File;
use Ameos\AmeosFilemanager\Domain\Model\Folder;
use Ameos\AmeosFilemanager\Domain\Repository\FileRepository;
use Ameos\AmeosFilemanager\Domain\Repository\FolderRepository;
use Ameos\AmeosFilemanager\Enum\Configuration;
use Ameos\AmeosFilemanager\Exception\AccessDeniedException;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\Driver\LocalDriver;
use TYPO3\CMS\Core\Resource\Exception\ExistingTargetFolderException;
use TYPO3\CMS\Core\Resource\Folder as ResourceFolder;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\PersistenceManager;
use TYPO3\CMS\Extbase\Persistence\Generic\QueryResult;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

class FolderService
{
    /**
     * @param FolderRepository $folderRepository
     * @param FileRepository $fileRepository
     * @param AccessService $accessService
     * @param CategoryService $categoryService
     * @param IndexationService $indexationService
     * @param UserService $userService
     * @param StorageRepository $storageRepository
     */
    public function __construct(
        private readonly FolderRepository $folderRepository,
        private readonly FileRepository $fileRepository,
        private readonly AccessService $accessService,
        private readonly CategoryService $categoryService,
        private readonly IndexationService $indexationService,
        private readonly UserService $userService,
        private readonly StorageRepository $storageRepository
    ) {
    }

    /**
     * return root folder
     *
     * @param array $settings
     * @return ?Folder
     */
    public function getRootFolder(array $settings): ?Folder
    {
        return $this->folderRepository->findByUid($settings[Configuration::SETTINGS_STARTFOLDER]);
    }

    /**
     * return true if $folder is the root folder or one of its subfolders
     *
     * @param ?Folder $folder
     * @param array $settings
     * @return bool
     */
    public function isInRootFolder(?Folder $folder, array $settings): bool
    {
        $rootFolder = $this->getRootFolder($settings);
        return $folder !== null && $rootFolder !== null && $folder->isChildOf($rootFolder->getUid());
    }

    /**
     * return true if $file is in the root folder or one of its subfolders
     *
     * @param ?File $file
     * @param array $settings
     * @return bool
     */
    public function isFileInRootFolder(?File $file, array $settings): bool
    {
        return $file !== null && $this->isInRootFolder($this->load((int)$file->getFolder()), $settings);
    }

    /**
     * return current folder
     * @param ?int $folderIdentifier
     * @param array $settings
     * @return ?Folder
     */
    public function getCurrentFolder(?int $folderIdentifier, array $settings): ?Folder
    {
        $rootFolder = $this->getRootFolder($settings);
        $currentFolder = $folderIdentifier ? $this->folderRepository->findByUid($folderIdentifier) : $rootFolder;

        // check if current folder is a child of root folder
        if (!$rootFolder || !$currentFolder || !$currentFolder->isChildOf($rootFolder->getUid())) {
            throw new AccessDeniedException(
                LocalizationUtility::translate('accessDenied', Configuration::EXTENSION_KEY)
            );
        }

        // check recursion TODO V12
      /*  if (
            FilemanagerUtility::hasTooMuchRecursion(
                $rootFolder,
                $currentFolder,
                $settings[Configuration::SETTINGS_RECURSION]
            )
        ) {
            throw new TooMuchRecursionException(LocalizationUtility::translate(
                'tooMuchRecursion',
                Configuration::EXTENSION_KEY));
        }*/


        return $currentFolder;
    }

    /**
     * load Folder
     *
     * @param int $identifier
     * @return ?Folder
     */
    public function load(int $identifier): ?Folder
    {
        return $this->folderRepository->findByUid($identifier) ?? null;
    }

    /**
     * load Folder
     *
     * @param ResourceFolder $folder
     * @return ?Folder
     */
    public function loadByResourceFolder(ResourceFolder $folder): ?Folder
    {
        return $this->loadByStorageAndIdentifier($folder->getStorage(), $folder->getIdentifier());
    }

    /**
     * load Folder
     *
     * @param ResourceStorage $storage
     * @param string $identifier
     * @return ?Folder
     */
    public function loadByStorageAndIdentifier(ResourceStorage $storage, string $identifier): ?Folder
    {
        $data = $this->folderRepository->findOneRawByStorageAndIdentifier($storage->getUid(), $identifier);
        return $data ? $this->load((int)$data['uid']) : null;
    }

    /**
     * remove folder
     *
     * @param Folder $folder
     * @return bool
     */
    public function remove(Folder $folder): bool
    {
        $storage = $this->storageRepository->getStorageObject($folder->getStorage());

        if ($folder && $this->accessService->canWriteFolder($folder)) {
            $storage->deleteFolder($this->loadResouceFolder($folder), true);
            $this->folderRepository->remove($folder);
            return true;
        }
        return false;
    }

    /**
     * find files for a folder
     *
     * @param Folder $folder
     * @param string $sort
     * @param string $direction
     * @return QueryResult
     */
    public function findFiles(Folder $folder, string $sort = 'sys_file.name', string $direction = 'ASC'): QueryResult
    {
        return $this->fileRepository->findFilesForFolder($folder, $sort, $direction);
    }

    /**
     * create folder from request
     *
     * @param Folder $parent
     * @param RequestInterface $request
     * @param array $settings
     * @return Folder
     */
    public function create(Folder $parent, RequestInterface $request, array $settings): Folder
    {
        $folder = new Folder();
        $storage = $this->storageRepository->getStorageObject($settings['storage']);
        $driver = GeneralUtility::makeInstance(LocalDriver::class);

        $title = $this->createPhysicalFolder(
            $storage->getFolder($parent->getIdentifier()),
            $driver->sanitizeFileName($request->getArgument('title'))
        );

        $folder->setUidParent($parent->getUid());
        $folder->setIdentifier($parent->getIdentifier() . $title . '/');
        $folder->setTitle($title);
        if ($this->userService->isUserLoggedIn()) {
            $folder->setFeUser($this->userService->getUserId());
        }

        $this->populateFolderFromRequest($folder, $request, $settings);

        $this->folderRepository->add($folder);
        $persitenceManager = GeneralUtility::makeInstance(PersistenceManager::class);
        $persitenceManager->persistAll();

        return $folder;
    }

    /**
     * update folder from request
     *
     * @param Folder $folder
     * @param RequestInterface $request
     * @param array $settings
     * @return Folder
     */
    public function update(Folder $folder, RequestInterface $request, array $settings): Folder
    {
        $storage = $this->storageRepository->getStorageObject($settings['storage']);
        $driver = GeneralUtility::makeInstance(LocalDriver::class);

        $title = $this->renamePhysicalFolder(
            $storage->getFolder($folder->getIdentifier()),
            $driver->sanitizeFileName($request->getArgument('title'))
        );

        $folder->setTitle($title);
        $folder->setIdentifier($folder->getParent()->getIdentifier() . $title . '/');
        $this->populateFolderFromRequest($folder, $request, $settings);

        $this->folderRepository->add($folder);
        $persitenceManager = GeneralUtility::makeInstance(PersistenceManager::class);
        $persitenceManager->persistAll();

        return $folder;
    }

    /**
     * unindex folder
     *
     * @param ResourceFolder $resourceFolder
     * @return void
     */
    public function unindex(ResourceFolder $resourceFolder): void
    {
        foreach ($resourceFolder->getSubfolders() as $subFolder) {
            $this->unindex($subFolder);
        }

        $folder = $this->loadByResourceFolder($resourceFolder);
        if ($folder) {
            $this->folderRepository->remove($folder);
            $persitenceManager = GeneralUtility::makeInstance(PersistenceManager::class);
            $persitenceManager->persistAll();
        }
    }

    /**
     * index resource folder
     *
     * @param ResourceFolder $resourceFolder
     * @return Folder
     */
    public function index(ResourceFolder $resourceFolder): Folder
    {
        $parent = $this->loadByResourceFolder($resourceFolder->getParentFolder());
        $storage = $resourceFolder->getStorage();
        $folderpath = $this->indexationService->getStorageRootpath($storage);
        $parentUid = 0;
        if (!is_null($parent)) {
            $folderpath .= $parent->getIdentifier();
            $parentUid = $parent->getUid();
        }
        $this->indexationService->indexFolder($storage, $folderpath, $parentUid);
        return $this->loadByResourceFolder($resourceFolder);
    }

    /**
     * reindex children folder after move
     *
     * @param Folder $folder
     * @return void
     */
    private function reindexChildren(Folder $folder): void
    {
        $children = $this->folderRepository->findBy(['uid_parent' => $folder->getUid()]);
        foreach ($children as $child) {
            $child->setIdentifier($folder->getIdentifier() . $child->getTitle() . '/');

            $this->folderRepository->add($child);
            $persitenceManager = GeneralUtility::makeInstance(PersistenceManager::class);
            $persitenceManager->persistAll();

            $this->reindexChildren($child);
        }
    }

    /**
     * rename folder
     *
     * @param ResourceFolder $resourceFolder
     * @param string $name
     * @return Folder
     */
    public function rename(ResourceFolder $resourceFolder, string $name): Folder
    {
        $folder = $this->loadByResourceFolder($resourceFolder);
        $parent = $this->loadByResourceFolder($resourceFolder->getParentFolder());

        $folder->setTitle($name);
        $folder->setIdentifier($parent->getIdentifier() . $name . '/');

        $this->folderRepository->add($folder);
        $persitenceManager = GeneralUtility::makeInstance(PersistenceManager::class);
        $persitenceManager->persistAll();

        foreach ($resourceFolder->getSubfolders() as $subFolder) {
            $this->moveResource($subFolder, $folder->getIdentifier());
        }

        return $folder;
    }

    /**
     * move resource folder
     *
     * @param ResourceFolder $resourceFolder
     * @param string $targetIdentifier
     * @return Folder
     */
    public function moveResource(ResourceFolder $resourceFolder, string $targetIdentifier): Folder
    {
        $target = $this->loadByStorageAndIdentifier($resourceFolder->getStorage(), $targetIdentifier);
        $folder = $this->loadByResourceFolder($resourceFolder);

        $folder->setUidParent($target->getUid());
        $folder->setIdentifier($target->getIdentifier() . $resourceFolder->getName() . '/');

        $this->folderRepository->add($folder);
        $persitenceManager = GeneralUtility::makeInstance(PersistenceManager::class);
        $persitenceManager->persistAll();

        foreach ($resourceFolder->getSubfolders() as $subFolder) {
            $this->moveResource($subFolder, $folder->getIdentifier());
        }

        return $folder;
    }

    /**
     * move resource folder
     *
     * @param Folder $folder
     * @param Folder $target
     * @return Folder
     */
    public function move(Folder $folder, Folder $target): Folder
    {
        $resourceFolder = $this->loadResouceFolder($folder);
        $resourceTarget = $this->loadResouceFolder($target);

        $folder->setUidParent($target->getUid());
        $folder->setIdentifier($target->getIdentifier() . $resourceFolder->getName() . '/');

        $this->folderRepository->add($folder);
        $persitenceManager = GeneralUtility::makeInstance(PersistenceManager::class);
        $persitenceManager->persistAll();

        $storage = $resourceFolder->getStorage();
        $storage->moveFolder($resourceFolder, $resourceTarget);

        $this->reindexChildren($folder);

        return $folder;
    }

    /**
     * copy a folder
     *
     * @param Folder $folder
     * @param Folder $target
     * @return Folder
     */
    public function copy(Folder $folder, Folder $target): Folder
    {
        $resourceFolder = $this->loadResouceFolder($folder);
        $resourceTarget = $this->loadResouceFolder($target);

        $storage = $resourceFolder->getStorage();
        $copiedFolder = $storage->copyFolder($resourceFolder, $resourceTarget);

        return $this->index($copiedFolder);
    }

    /**
     * return number of files
     *
     * @param Folder $folder
     * @return int
     */
    public function getNumberOfFiles(Folder $folder): int
    {
        return $this->folderRepository->countFilesForFolder($folder);
    }

    /**
     * return size of files
     *
     * @param Folder $folder
     * @return int
     */
    public function getSizeOfFiles(Folder $folder): int
    {
        return $this->folderRepository->countFilesizeForFolder($folder);
    }

    /**
     * load resource folder
     *
     * @param Folder $folder
     * @return ResourceFolder
     */
    private function loadResouceFolder(Folder $folder): ResourceFolder
    {
        $storage = $this->storageRepository->getStorageObject($folder->getStorage());
        return $storage->getFolder($folder->getIdentifier());
    }

    /**
     * create physical folder and return title
     *
     * @param ResourceFolder $resourceFolder
     * @param string $title
     * @return string
     */
    private function createPhysicalFolder(ResourceFolder $resourceFolder, string $title): string
    {
        try {
            $resourceFolder->createFolder($title);
            return $title;
        } catch (ExistingTargetFolderException $e) {
            $title = $this->appendSuffixToFolderName($title);
            return $this->createPhysicalFolder($resourceFolder, $title);
        }
    }

    /**
     * rename physical folder and return new title
     *
     * @param ResourceFolder $resourceFolder
     * @param string $title
     * @return string
     */
    private function renamePhysicalFolder(ResourceFolder $resourceFolder, string $title): string
    {
        $newFolderPath = Environment::getPublicPath()
            . '/'
            . preg_replace('/\/$/i', '', $resourceFolder->getStorage()->getConfiguration()['basePath'])
            . preg_replace(
                '/\/' . $resourceFolder->getName() . '\/$/',
                '/' . $title . '/',
                $resourceFolder->getIdentifier()
            );
        if (is_dir($newFolderPath)) {
            $title = $this->appendSuffixToFolderName($title);
            return $this->renamePhysicalFolder($resourceFolder, $title);
        }
        $resourceFolder->rename($title);
        return $title;
    }

    /**
     * append suffix to folder name
     *
     * @param string $name
     * @return string
     */
    private function appendSuffixToFolderName(string $name): string
    {
        if (preg_match('/(\d+)$/i', $name, $matches)) {
            return preg_replace('/\d+$/i', (string)((int)$matches[1] + 1), $name);
        }
        return $name . '_1';
    }

    /**
     * populate folder from request
     *
     * @param Folder $folder
     * @param RequestInterface $request
     * @param array $settings
     * @return void
     */
    private function populateFolderFromRequest(Folder $folder, RequestInterface $request, array $settings): void
    {
        $folder->setStorage((int)$settings['storage']);
        if ($request->hasArgument('description')) {
            $folder->setDescription($request->getArgument('description'));
        }
        if ($request->hasArgument('keywords')) {
            $folder->setKeywords($request->getArgument('keywords'));
        }
        if ($request->hasArgument('no_read_access')) {
            $folder->setNoReadAccess((bool)$request->getArgument('no_read_access'));
        }
        if ($request->hasArgument('no_write_access')) {
            $folder->setNoWriteAccess((bool)$request->getArgument('no_write_access'));
        }
        if ($request->hasArgument('fe_group_read')) {
            $folder->setArrayFeGroupRead($request->getArgument('fe_group_read'));
        }
        if ($request->hasArgument('fe_group_write')) {
            $folder->setArrayFeGroupWrite($request->getArgument('fe_group_write'));
        }
        if ($request->hasArgument('fe_group_addfile')) {
            $folder->setArrayFeGroupAddfile($request->getArgument('fe_group_addfile'));
        }
        if ($request->hasArgument('fe_group_addfolder')) {
            $folder->setArrayFeGroupAddfolder($request->getArgument('fe_group_addfolder'));
        }
        if ($request->hasArgument('categories')) {
            $newCategories = new ObjectStorage();
            $categoriesIds = $request->getArgument('categories');
            if (!empty($categoriesIds)) {
                $categories = $this->categoryService->getCategories(empty($categoriesIds) ? [] : $categoriesIds);
                foreach ($categories as $category) {
                    $newCategories->attach($category);
                }
            }
            $folder->setCategories($newCategories);
        }
        $folder->setOwnerHasReadAccess(
            isset($settings['newFolder']['owner_has_read_access'])
                ? $settings['newFolder']['owner_has_read_access']
                : 1
        );
        $folder->setOwnerHasWriteAccess(
            isset($settings['newFolder']['owner_has_write_access'])
                ? $settings['newFolder']['owner_has_write_access']
                : 1
        );
    }
}
