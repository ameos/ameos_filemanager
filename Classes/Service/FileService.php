<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\Service;

use Ameos\AmeosFilemanager\Domain\Model\File;
use Ameos\AmeosFilemanager\Domain\Model\Folder;
use Ameos\AmeosFilemanager\Domain\Repository\FileRepository;
use Ameos\AmeosFilemanager\Enum\Configuration;
use Ameos\AmeosFilemanager\Utility\FilemanagerUtility;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\File as ResourceFile;
use TYPO3\CMS\Core\Resource\Index\MetaDataRepository;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Resource\TextExtraction\TextExtractorRegistry;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;
use TYPO3\CMS\Extbase\Persistence\Generic\QueryResult;
use TYPO3\CMS\Extbase\Persistence\ObjectStorage;

class FileService
{
    /**
     * @param ResourceFactory $resourceFactory
     * @param FileRepository $fileRepository
     * @param MetaDataRepository $metaDataRepository
     * @param UserService $userService
     * @param CategoryService $categoryService
     * @param ConnectionPool $connectionPool
     */
    public function __construct(
        private readonly ResourceFactory $resourceFactory,
        private readonly FileRepository $fileRepository,
        private readonly MetaDataRepository $metaDataRepository,
        private readonly UserService $userService,
        private readonly CategoryService $categoryService,
        private readonly ConnectionPool $connectionPool
    ) {
    }

    /**
     * load File
     *
     * @param int $identifier
     * @return ?File
     */
    public function load(int $identifier): ?File
    {
        /** @var ?File */
        $file = $this->fileRepository->findByUid($identifier) ?? null;

        if ($file) {
            $categories = $this->categoryService->retrieveForFile($file);
            $storage = new ObjectStorage();
            foreach ($categories as $category) {
                $storage->attach($category);
            }

            $file->setCategories($storage);
        }

        return $file;
    }

    /**
     * add a new File to Folder
     *
     * @param ResourceFile $file
     * @param Folder $folder
     * @return ?File
     */
    public function add(ResourceFile $file, Folder $folder): ?File
    {
        $file = $this->load($file->getUid());

        $this->metaDataRepository->update($file->getUid(), ['folder_uid' => $folder->getUid()]);

        return $file;
    }

    /**
     * remove file
     *
     * @param File $file
     * @return bool
     */
    public function remove(File $file): bool
    {
        $file->getOriginalResource()->getStorage()->deleteFile($file->getOriginalResource());
        return true;
    }

    /**
     * update a file from a request
     *
     * @param File $file
     * @param RequestInterface $request
     * @param array $settings
     * @return File
     */
    public function update(File $file, RequestInterface $request, array $settings): File
    {
        $properties = $this->populatePropertiesFromRequest($request, $settings);
        $this->metaDataRepository->update($file->getUid(), $properties);

        $categories = $request->hasArgument('categories') ? $request->getArgument('categories') : [];
        if (!is_array($categories)) {
            $categories = array_filter(explode(',', $categories));
        }

        $this->categoryService->attachToFile(array_map('intval', $categories), $file);

        $this->indexContent($file);

        return $file;
    }

    /**
     * move file
     *
     * @param File $file
     * @param Folder $targetFolder
     */
    public function move(File $file, Folder $targetFolder)
    {
        $storage = $file->getOriginalResource()->getStorage();
        $folder = $storage->getFolder($targetFolder->getIdentifier());
        $storage->moveFile($file->getOriginalResource(), $folder);
        $this->metaDataRepository->update($file->getUid(), ['folder_uid' => $targetFolder->getUid()]);
    }

    /**
     * copy file
     *
     * @param File $file
     * @param Folder $targetFolder
     * @return File
     */
    public function copy(File $file, Folder $targetFolder): File
    {
        $resourceFile = $file->getOriginalResource();
        $storage = $resourceFile->getStorage();
        $folder = $storage->getFolder($targetFolder->getIdentifier());
        /** @var ResourceFile */
        $newFile = $storage->copyFile($resourceFile, $folder);

        $properties = array_intersect_key(
            $this->metaDataRepository->findByFile($resourceFile),
            array_flip(['title', 'description', 'alternative', 'keywords'])
        );
        $properties['folder_uid'] = $targetFolder->getUid();
        $this->metaDataRepository->update($newFile->getUid(), $properties);

        return $this->load($newFile->getUid());
    }

    /**
     * return true if file is an image
     *
     * @param File $file
     * @return bool
     */
    public function isImage(File $file): bool
    {
        return $this->getOriginalFileResource($file)->getType() === ResourceFile::FILETYPE_IMAGE;
    }

    /**
     * return ResourceFile corresponding to File
     *
     * @param File $file
     * @return ResourceFile
     */
    private function getOriginalFileResource(File $file): ResourceFile
    {
        return $this->resourceFactory->getFileObject($file->getUid());
    }

    /**
     * populate file from request
     *
     * @param RequestInterface $request
     * @param array $settings
     * @return array
     */
    public function populatePropertiesFromRequest(RequestInterface $request, array $settings): array
    {
        $properties = [];
        foreach (['title', 'description', 'keywords'] as $field) {
            if ($request->hasArgument($field)) {
                $properties[$field] = $request->getArgument($field);
            }
        }
        if ($request->hasArgument('fe_group_read')) {
            $groups = $request->getArgument('fe_group_read');
            $properties['fe_group_read'] = is_array($groups) ? implode(',', $groups) : $groups;
        }
        if ($request->hasArgument('fe_group_write')) {
            $groups = $request->getArgument('fe_group_write');
            $properties['fe_group_write'] = is_array($groups) ? implode(',', $groups) : $groups;
        }

        $properties['owner_has_read_access'] =
            isset($settings['newFile']['owner_has_read_access'])
                ? $settings['newFile']['owner_has_read_access']
                : 1;

        $properties['owner_has_write_access'] =
            isset($settings['newFile']['owner_has_write_access'])
                ? $settings['newFile']['owner_has_write_access']
                : 1;

        return $properties;
    }

    /**
     * index file content
     *
     * @param File $file
     * @return void
     */
    public function indexContent($file): void
    {
        if (FilemanagerUtility::fileContentSearchEnabled()) {
            $textExtractorRegistry = GeneralUtility::makeInstance(TextExtractorRegistry::class);
            try {
                $originalResource = $this->getOriginalFileResource($file);
                $textExtractor = $textExtractorRegistry->getTextExtractor($originalResource);
                if (!is_null($textExtractor)) {
                    $this->connectionPool->getConnectionForTable(Configuration::TABLENAME_CONTENT)
                        ->insert(
                            Configuration::TABLENAME_CONTENT,
                            [
                                'file' => $file->getUid(),
                                'content' => $textExtractor->extractText($originalResource),
                            ]
                        );
                }
            } catch (\Exception $e) {
                //
            }
        }
    }

    /**
     * search files in root folder
     *
     * @param Folder $root
     * @param string $query
     * @param string $sort
     * @param string $direction
     * @return QueryResult
     */
    public function search(
        Folder $root,
        string $query,
        string $sort = 'sys_file.name',
        string $direction = 'ASC'
    ): QueryResult {
        return $this->fileRepository->search($root, $query, $sort, $direction);
    }
}
