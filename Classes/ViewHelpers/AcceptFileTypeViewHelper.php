<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\ViewHelpers;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

class AcceptFileTypeViewHelper extends AbstractViewHelper
{
    /**
     * Arguments initialization
     */
    public function initializeArguments(): void
    {
        $this->registerArgument('allowedFileTypes', 'string', 'Comma separated list of extensions', false);
    }

    /**
     * accept attribute for upload file
     *
     * @return string
     */
    public function render(): string
    {
        $allowedFileTypes = $this->arguments['allowedFileTypes'] ?? $this->renderChildren();

        $allowedFileTypes = array_map(function ($v) {
            return '.' . $v;
        }, GeneralUtility::trimExplode(',', (string)$allowedFileTypes, true));
        return implode(',', $allowedFileTypes);
    }
}
