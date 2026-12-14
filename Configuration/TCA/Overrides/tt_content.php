<?php

use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

defined('TYPO3') or die('Access denied');

// register plugin as content element (CType), with its flexform
ExtensionUtility::registerPlugin(
    'AmeosFilemanager',
    'FeFilemanagerExplorer',
    'LLL:EXT:ameos_filemanager/Resources/Private/Language/locallang_be.xlf:plugin.fe_filemanager_explorer.title',
    'extension-ameosfilemanager-main',
    'plugins',
    'LLL:EXT:ameos_filemanager/Resources/Private/Language/locallang_be.xlf:plugin.fe_filemanager_explorer.description',
    'FILE:EXT:ameos_filemanager/Configuration/FlexForms/Explorer.xml'
);
