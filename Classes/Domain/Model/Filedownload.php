<?php

declare(strict_types=1);

namespace Ameos\AmeosFilemanager\Domain\Model;

use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

class Filedownload extends AbstractEntity
{
    /**
     * @var File
     */
    protected $file;

    /**
     * @var int
     */
    protected $crdate;

    /**
     * @var int
     */
    protected $userDownload;

    /**
     * @return File
     */
    public function getFile()
    {
        return $this->file;
    }

    /**
     * @return int
     */
    public function getCrdate()
    {
        return $this->crdate;
    }

    /**
     * Setter for file
     *
     * @param File $file
     */
    public function setFile($file)
    {
        $this->file = $file;
    }

    /**
     * Setter for crdate
     *
     * @param int $crdate
     */
    public function setCrdate($crdate)
    {
        $this->crdate = $crdate;
    }

    /**
     * Setter for downloader
     *
     * @param int $userDownload uid of the frontend user
     */
    public function setUserDownload($userDownload)
    {
        $this->userDownload = $userDownload;
    }
}
