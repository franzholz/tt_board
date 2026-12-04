<?php
declare(strict_types=1);

namespace JambageCom\TtBoard\Domain;

/***************************************************************
*  Copyright notice
*
*  (c) 2026 Franz Holzinger (franz@ttproducts.de)
*  All rights reserved
*
*  This script is part of the Typo3 project. The Typo3 project is
*  free software; you can redistribute it and/or modify
*  it under the terms of the GNU General Public License as published by
*  the Free Software Foundation; either version 2 of the License, or
*  (at your option) any later version.
*
*  The GNU General Public License can be found at
*  http://gnu.org.
*  A copy is found in the textfile GPL.txt and important notices to the license
*  from the author is found in LICENSE.txt distributed with these scripts.
*
*  This script is distributed in the hope that it will be useful,
*  but WITHOUT ANY WARRANTY; without even the implied warranty of
*  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
*  GNU General Public License for more details.
*
*  This copyright notice MUST APPEAR in all copies of the script!
***************************************************************/

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Variable storage for a forum/board in tree or list style
 *
 * @author  Kasper Skårhøj  <kasperYYYY@typo3.com>
 * @author  Franz Holzinger <franz@ttproducts.de>
 */
class Composite implements SingletonInterface
{
    protected ?ContentObjectRenderer $cObj = null;
    protected string $extensionKey = 'tt_board';
    protected string $prefixId = '';
    protected mixed $alternativeLayouts = '';
    protected mixed $allowCaching = '';
    protected array $conf = [];
    protected array $config = [];
    protected string $pid_list = '';

    protected int|string $tt_board_uid = '';
    protected int $pid = 0;
    protected int|string $pidForum = '';
    protected string $orig_templateCode = '';
    protected array $typolink_conf = [];

    protected string $errorMessage = '';
    protected mixed $languageObj = null;
    protected mixed $markerObj = null;
    protected mixed $modelObj = null;
    protected ?ServerRequestInterface $request = null;
    protected ?Context $context = null;

    public function __construct(?Context $context = null)
    {
        $this->context = $context;
    }

    public function setCObj(?ContentObjectRenderer $value): void
    {
        $this->cObj = $value;
    }

    public function getCObj(): ?ContentObjectRenderer
    {
        return $this->cObj;
    }

    public function setExtensionKey(string $value): void
    {
        $this->extensionKey = $value;
    }

    public function getExtensionKey(): string
    {
        return $this->extensionKey;
    }

    public function setPrefixId(string $value): void
    {
        $this->prefixId = $value;
    }

    public function getPrefixId(): string
    {
        return $this->prefixId;
    }

    public function setAlternativeLayouts(mixed $value): void
    {
        $this->alternativeLayouts = $value;
    }

    public function getAlternativeLayouts(): mixed
    {
        return $this->alternativeLayouts;
    }

    public function setAllowCaching(mixed $value): void
    {
        $this->allowCaching = $value;
    }

    public function getAllowCaching(): mixed
    {
        return $this->allowCaching;
    }

    public function setConf(array $value): void
    {
        $this->conf = $value;
    }

    public function getConf(): array
    {
        return $this->conf;
    }

    public function setConfig(array $value): void
    {
        $this->config = $value;
    }

    public function getConfig(): array
    {
        return $this->config;
    }

    public function setPidList(string|int $value): void
    {
        $this->pid_list = (string)$value;
    }

    public function getPidList(): string
    {
        return $this->pid_list;
    }

    public function setTtBoardUid(int|string $value): void
    {
        $this->tt_board_uid = $value;
    }

    public function getTtBoardUid(): int|string
    {
        return $this->tt_board_uid;
    }

    public function setPid(int|string $value): void
    {
        $this->pid = (int)$value;
    }

    public function getPid(): int
    {
        return $this->pid;
    }

    public function setPidForum(int|string $value): void
    {
        $this->pidForum = $value;
    }

    public function getPidForum(): int|string
    {
        return $this->pidForum;
    }

    public function setOrigTemplateCode(string $value): void
    {
        $this->orig_templateCode = $value;
    }

    public function getOrigTemplateCode(): string
    {
        return $this->orig_templateCode;
    }

    public function setTypolinkConf(array $value): void
    {
        $this->typolink_conf = $value;
    }

    public function getTypolinkConf(): array
    {
        return $this->typolink_conf;
    }

    public function setErrorMessage(string $value): void
    {
        $this->errorMessage = $value;
    }

    public function getErrorMessage(): string
    {
        return $this->errorMessage;
    }

    public function setLanguageObj(mixed $value): void
    {
        $this->languageObj = $value;
    }

    public function getLanguageObj(): mixed
    {
        return $this->languageObj;
    }

    public function setMarkerObj(mixed $value): void
    {
        $this->markerObj = $value;
    }

    public function getMarkerObj(): mixed
    {
        return $this->markerObj;
    }

    public function setModelObj(mixed $value): void
    {
        $this->modelObj = $value;
    }

    public function getModelObj(): mixed
    {
        return $this->modelObj;
    }

    public function setRequest(?ServerRequestInterface $value): void
    {
        $this->request = $value;
    }

    public function getRequest(): ?ServerRequestInterface
    {
        return $this->request;
    }

    public function setContext(?Context $context): void
    {
        $this->context = $context;
    }

    public function getContext(): Context
    {
        if ($this->context === null) {
            $this->context = GeneralUtility::makeInstance(Context::class);
        }

        return $this->context;
    }
}
