<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\EventListener\Backend;

use Ameos\AmeosFilemanager\Domain\Repository\FolderRepository;
use TYPO3\CMS\Backend\View\Event\PageContentPreviewRenderingEvent;
use TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;

class PreviewEventListener
{
    public const PLUGIN_CTYPE = 'ameosfilemanager_fefilemanagerexplorer';

    /**
     * @param FlexFormTools $flexFormTools
     * @param StorageRepository $storageRepository
     * @param FolderRepository $folderRepository
     * @param ConnectionPool $connectionPool
     * @param ViewFactoryInterface $viewFactory
     */
    public function __construct(
        private readonly FlexFormTools $flexFormTools,
        private readonly StorageRepository $storageRepository,
        private readonly FolderRepository $folderRepository,
        private readonly ConnectionPool $connectionPool,
        private readonly ViewFactoryInterface $viewFactory
    ) {
    }

    /**
     * invoke listener
     *
     * @param PageContentPreviewRenderingEvent $event
     * @return void
     */
    public function __invoke(PageContentPreviewRenderingEvent $event): void
    {
        if ($event->getTable() !== 'tt_content' || $event->getRecordType() !== self::PLUGIN_CTYPE) {
            return;
        }

        // raw flexform xml of the content element
        $flexformXml = (string)$this->connectionPool
            ->getConnectionForTable('tt_content')
            ->select(['pi_flexform'], 'tt_content', ['uid' => $event->getRecord()->getUid()])
            ->fetchOne();
        $flexform = $flexformXml !== '' ? $this->flexFormTools->convertFlexFormContentToArray($flexformXml) : [];

        $storage = $this->storageRepository->findByUid((int)($flexform['settings']['storage'] ?? 0));
        $folder = $this->folderRepository->findByUid((int)($flexform['settings']['startFolder'] ?? 0));

        $view = $this->viewFactory->create(new ViewFactoryData(
            templatePathAndFilename: 'EXT:ameos_filemanager/Resources/Private/Templates/Backend/Preview.html'
        ));
        $view->assign('folder', $folder ? $folder->getTitle() : '');
        $view->assign('storage', $storage ? $storage->getName() : '');

        $event->setPreviewContent($view->render());
    }
}
