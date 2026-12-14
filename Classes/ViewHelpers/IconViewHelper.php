<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\ViewHelpers;

use Ameos\AmeosFilemanager\Utility\FilemanagerUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

class IconViewHelper extends AbstractViewHelper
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
     * Arguments initialization
     */
    public function initializeArguments(): void
    {
        $this->registerArgument('type', 'string', 'File type', true);
    }

    /**
     * Renders icon of extension $type
     *
     * @return string
     */
    public function render(): string
    {
        return FilemanagerUtility::getImageIconeTagForType((string)$this->arguments['type']);
    }
}
