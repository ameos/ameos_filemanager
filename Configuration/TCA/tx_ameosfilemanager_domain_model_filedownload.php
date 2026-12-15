<?php

defined('TYPO3') or die('Access denied');

$ll = 'LLL:EXT:ameos_filemanager/Resources/Private/Language/locallang_db.xlf:tx_ameosfilemanager_domain_model_filedownload';

return [
    'ctrl' => [
        'title'          => $ll,
        'label'          => 'file',
        'tstamp'         => 'tstamp',
        'crdate'         => 'crdate',
        'delete'         => 'deleted',
        'enablecolumns'  => ['disabled' => 'hidden'],
        'hideTable'      => true,
        'default_sortby' => 'ORDER BY crdate',
        'iconfile'       => 'EXT:ameos_filemanager/Resources/Public/Icons/Extension.svg',
    ],
    'types'       => ['0' => ['showitem' => 'file,crdate,user_download']],
    'columns'     => [
        'hidden' => [
            'exclude' => 1,
            'label'   => 'LLL:EXT:core/Resources/Private/Language/locallang_general.xlf:LGL.hidden',
            'config'  => [
                'type'    => 'check',
                'default' => '0',
            ],
        ],
        'crdate' => [
            'exclude' => 0,
            'label'   => 'LLL:EXT:core/Resources/Private/Language/locallang_general.xlf:LGL.creationDate',
            'config'  => [
                'type' => 'input',
            ],
        ],
        'user_download' => [
            'exclude' => 0,
            'label'   => 'LLL:EXT:ameos_filemanager/Resources/Private/Language/locallang_db.xlf:general.fe_user',
            'config'  => [
                'type'                => 'select',
                'renderType'          => 'selectSingle',
                'size'                => 5,
                'maxitems'            => 1,
                'foreign_table'       => 'fe_users',
                'foreign_table_where' => 'ORDER BY fe_users.uid',
            ],
        ],
        'file' => [
            'exclude' => 0,
            'label'   => $ll . '.file',
            'config'  => [
                'type'                => 'select',
                'renderType'          => 'selectSingle',
                'foreign_table'       => 'sys_file_reference',
                'foreign_table_where' => 'ORDER BY sys_file_reference.title',
            ],
        ],
    ],
];
