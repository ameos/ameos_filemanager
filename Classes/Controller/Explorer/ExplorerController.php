<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\Controller\Explorer;

use Ameos\AmeosFilemanager\Enum\Configuration;
use Ameos\AmeosFilemanager\Exception\AccessDeniedException;
use Ameos\AmeosFilemanager\Service\AssetService;
use Ameos\AmeosFilemanager\Service\ExplorerService;
use Ameos\AmeosFilemanager\Service\FileService;
use Ameos\AmeosFilemanager\Service\FolderService;
use Ameos\AmeosFilemanager\Service\TreeService;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Http\ForwardResponse;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use Ameos\AmeosFilemanager\Service\UserService;


class ExplorerController extends ActionController
{
    public const CONTROLLER_KEY = 'Explorer\Explorer';
    public const ARG_FOLDER = 'folder';
    public const ARG_DIR = 'direction';
    public const ARG_SORT = 'sort';
    public const ARG_DISPLAYMODE = 'displaymode';
    public const ARG_QUERY = 'query';
    public const EDITING_ACTIONS = ['edit', 'delete', 'addsubfolder'];

    /**
     * @param ExplorerService $explorerService
     * @param FolderService $folderService
     * @param FileService $fileService
     * @param TreeService $treeService
     * @param AssetService $assetService
     */
    public function __construct(
        private readonly ExplorerService $explorerService,
        private readonly FolderService $folderService,
        private readonly FileService $fileService,
        private readonly TreeService $treeService,
        private readonly AssetService $assetService,
        private readonly UserService $userService,
    ) {
    }

    /**
     * Main explorer action
     *
     * @return ResponseInterface
     */
    protected function indexAction(): ResponseInterface
    {
        $this->assetService->addCommonAssets($this->settings);

        $contentId = (int)$this->request->getAttribute('currentContentObject')->data['uid'];

        $folderIdentifier = null;
        if ($this->request->hasArgument(self::ARG_FOLDER)) {
            $folderIdentifier = (int)$this->request->getArgument(self::ARG_FOLDER);
        }

        $displayMode = $this->explorerService->getCurrentDisplayMode(
            explode(',', $this->settings['availableMode']),
            $contentId
        );
        try {
            $rootFolder = $this->folderService->getRootFolder($this->settings);
            $currentFolder = $this->folderService->getCurrentFolder($folderIdentifier, $this->settings);
        } catch (AccessDeniedException $e) {
            return $this->accessDenied($e->getMessage());
        }
        $tree = $this->treeService->getFoldersTree([$rootFolder]);
        $sort = $this->request->hasArgument(self::ARG_SORT) ? $this->request->getArgument(self::ARG_SORT) : 'sys_file.name';
        $direction = $this->request->hasArgument(self::ARG_DIR) ? $this->request->getArgument(self::ARG_DIR) : 'ASC';

        $allowedActionsOnFiles = GeneralUtility::trimExplode(',', $this->settings['allowedActionsOnFiles']);
        $allowedActionsOnFolders = GeneralUtility::trimExplode(',', $this->settings['allowedActionsOnFolders']);
        if (!$this->userService->editingAllowed($this->settings)) {
            $allowedActionsOnFiles = array_diff($allowedActionsOnFiles, self::EDITING_ACTIONS);
            $allowedActionsOnFolders = array_diff($allowedActionsOnFolders, self::EDITING_ACTIONS);
        }

        // assign data to the view
        $this->view->assign('root_folder', $rootFolder);
        $this->view->assign('current_folder', $currentFolder);
        $this->view->assign('tree', $tree);
        $this->view->assign('flat_tree', $this->treeService->flatten($tree));
        $this->view->assign('current_folder_children', $this->treeService->getFoldersChildren([$currentFolder], $sort, $direction));
        $this->view->assign('files', $this->folderService->findFiles($currentFolder, $sort, $direction));
        $this->view->assign('sort', $sort);
        $this->view->assign('direction', $direction);
        $this->view->assign('has_many_display_mode', (count(explode(',', $this->settings['availableMode'])) > 1));
        $this->view->assign('display_mode', $displayMode);
        $this->view->assign('columns_table', GeneralUtility::trimExplode(',', $this->settings['columnsTable']));
        $this->view->assign('allowed_actions_files', $allowedActionsOnFiles);
        $this->view->assign('allowed_actions_folders', $allowedActionsOnFolders);

        return $this->htmlResponse();
    }

    /**
     * Update display mode action
     *
     * @return ResponseInterface
     */
    protected function updateDisplayModeAction(): ResponseInterface
    {
        if ($this->request->hasArgument(self::ARG_DISPLAYMODE)) {
            $contentId = (int)$this->request->getAttribute('currentContentObject')->data['uid'];
            $this->explorerService->updateDisplayMode($contentId, $this->request->getArgument(self::ARG_DISPLAYMODE));
        }

        return $this->redirect(
            'index',
            null,
            null,
            [self::ARG_FOLDER => $this->request->getArgument(self::ARG_FOLDER)]
        );
    }

    /**
     * Display errors (flash messages)
     *
     * @return ResponseInterface
     */
    protected function errorsAction(): ResponseInterface
    {
        $this->assetService->addCommonAssets($this->settings);
        return $this->htmlResponse();
    }

    /**
     * Search action
     *
     * @return ResponseInterface
     */
    protected function searchAction(): ResponseInterface
    {
        $this->assetService->addCommonAssets($this->settings);

        if (!$this->request->hasArgument(self::ARG_QUERY)
            || trim((string)$this->request->getArgument(self::ARG_QUERY)) === ''
        ) {
            return $this->redirect('index');
        }

        $contentId = (int)$this->request->getAttribute('currentContentObject')->data['uid'];

        $displayMode = $this->explorerService->getCurrentDisplayMode(
            explode(',', $this->settings['availableMode']),
            $contentId
        );
        $rootFolder = $this->folderService->getRootFolder($this->settings);
        if (!$rootFolder) {
            return $this->accessDenied(
                LocalizationUtility::translate('accessDenied', Configuration::EXTENSION_KEY)
            );
        }

        $tree = $this->treeService->getFoldersTree([$rootFolder]);
        $sort = $this->request->hasArgument(self::ARG_SORT) ? $this->request->getArgument(self::ARG_SORT) : 'sys_file.name';
        $direction = $this->request->hasArgument(self::ARG_DIR) ? $this->request->getArgument(self::ARG_DIR) : 'ASC';
        $files = $this->fileService->search($rootFolder, $this->request->getArgument(self::ARG_QUERY), $sort, $direction);

        // assign data to the view
        $this->view->assign('current_query', $this->request->getArgument(self::ARG_QUERY));
        $this->view->assign('files', $files);
        $this->view->assign('root_folder', $rootFolder);
        $this->view->assign('current_folder', $rootFolder);
        $this->view->assign('tree', $tree);
        $this->view->assign('flat_tree', $this->treeService->flatten($tree));
        $this->view->assign('has_many_display_mode', (count(explode(',', $this->settings['availableMode'])) > 1));
        $this->view->assign('display_mode', $displayMode);
        $this->view->assign('columns_table', GeneralUtility::trimExplode(',', $this->settings['columnsTable']));
        $this->view->assign(
            'allowed_actions_files',
            GeneralUtility::trimExplode(',', $this->settings['allowedActionsOnFiles'])
        );
        $this->view->assign(
            'allowed_actions_folders',
            GeneralUtility::trimExplode(',', $this->settings['allowedActionsOnFolders'])
        );

        if ($this->request->hasArgument(self::ARG_DIR)) {
            $this->view->assign('direction', $this->request->getArgument(self::ARG_DIR));
        }

        return $this->htmlResponse();
    }

    /**
     * Display an access denied message instead of the explorer
     *
     * @param string $message
     * @return ResponseInterface
     */
    protected function accessDenied(string $message): ResponseInterface
    {
        $this->addFlashMessage($message, '', ContextualFeedbackSeverity::ERROR, false);
        return (new ForwardResponse('errors'))->withControllerName(self::CONTROLLER_KEY);
    }
}
