<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\ViewHelpers\File;

use Ameos\AmeosFilemanager\Enum\Configuration;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

class FilesizeViewHelper extends AbstractViewHelper
{
    /**
     * Arguments initialization
     */
    public function initializeArguments(): void
    {
        $this->registerArgument('size', 'mixed', 'File Size', true);
    }

    /**
     * Renders human readable file size
     *
     * @return string
     */
    public function render(): string
    {
        $size = (string)$this->arguments['size'];
        $stringLength = strlen($size);
        $temp = $stringLength % 3;
        $packOfThree = (int)floor($stringLength / 3);
        if ($temp != 0) {
            $newString = substr($size, 0, $temp) . '.' . substr($size, $temp);
        } else {
            $newString = substr($size, 0, 3) . '.' . substr($size, 3);
            $packOfThree--;
        }
        return round((float)$newString, 2) . ' ' . $this->getUnit($packOfThree);
    }

    /**
     * return unit
     * @param int $packOfThree
     * @return string
     */
    protected function getUnit(int $packOfThree): string
    {
        $unit = '';
        switch ($packOfThree) {
            case 0:
                $unit = LocalizationUtility::translate('filesizeO', Configuration::EXTENSION_KEY);
                break;
            case 1:
                $unit = LocalizationUtility::translate('filesizeKO', Configuration::EXTENSION_KEY);
                break;
            case 2:
                $unit = LocalizationUtility::translate('filesizeMO', Configuration::EXTENSION_KEY);
                break;
            case 3:
                $unit = LocalizationUtility::translate('filesizeGO', Configuration::EXTENSION_KEY);
                break;
            case 4:
                $unit = LocalizationUtility::translate('filesizeTO', Configuration::EXTENSION_KEY);
                break;
            case 5:
                $unit = LocalizationUtility::translate('filesizePO', Configuration::EXTENSION_KEY);
                break;
            default:
                $unit = '';
                break;
        }
        return (string)$unit;
    }
}
