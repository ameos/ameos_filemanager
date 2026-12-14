<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\ViewHelpers;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

class OwnerViewHelper extends AbstractViewHelper
{
    /**
     * @var bool
     */
    protected $escapeChildren = false;

    /**
     * @var bool
     */
    protected $escapeOutput = false;

    /**
     * @param ConnectionPool $connectionPool
     */
    public function __construct(private readonly ConnectionPool $connectionPool)
    {
    }

    /**
     * Arguments initialization
     */
    public function initializeArguments(): void
    {
        $this->registerArgument('object', 'object', 'File or Folder', true);
    }

    /**
     * Renders children with the owner (fe_users record) of the file or folder
     *
     * @return string
     */
    public function render(): string
    {
        $ownerId = $this->arguments['object']->getFeuser();
        if ($ownerId) {
            $owner = $this->connectionPool
                ->getConnectionForTable('fe_users')
                ->select(['*'], 'fe_users', ['uid' => (int)$ownerId])
                ->fetchAssociative();
            if ($owner) {
                $templateVariableContainer = $this->renderingContext->getVariableProvider();
                $templateVariableContainer->add('owner', $owner);
                $output = (string)$this->renderChildren();
                $templateVariableContainer->remove('owner');
                return $output;
            }
        }

        return '';
    }
}
