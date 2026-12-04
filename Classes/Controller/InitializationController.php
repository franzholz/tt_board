<?php
declare(strict_types=1);

namespace JambageCom\TtBoard\Controller;

/***************************************************************
*  Copyright notice
*
*  (c) 2018 Kasper Skårhøj <kasperYYYY@typo3.com>
*  All rights reserved
*
*  This script is part of the TYPO3 project. The TYPO3 project is
*  free software; you can redistribute it and/or modify
*  it under the terms of the GNU General Public License as published by
*  the Free Software Foundation; either version 2 of the License, or
*  (at your option) any later version.
*
*  The GNU General Public License can be found at
*  http://www.gnu.org/copyleft/gpl.html.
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

use JambageCom\TtBoard\Api\Localization;
use JambageCom\TtBoard\Domain\Composite;
use JambageCom\TtBoard\Domain\TtBoard;
use JambageCom\TtBoard\View\Marker;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Service\MarkerBasedTemplateService;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Initialization controller for a forum/board in tree or list style
 *
 * @author Kasper Skårhøj <kasperYYYY@typo3.com>
 * @author Franz Holzinger <franz@ttproducts.de>
 */
class InitializationController implements SingletonInterface
{
    /**
     * Does the initialization stuff
     *
     * @return bool false in error case, true if successful
     */
    public function init(
        ?Composite &$composite,
        string &$content,
        ServerRequestInterface $request,
        ContentObjectRenderer $cObj,
        array $conf,
        string $extensionKey,
        int|string $uid,
        string $prefixId
    ): bool {
        if (!ExtensionManagementUtility::isLoaded('div2007')) {
            $content = 'Error in Board Extension (' . $extensionKey . '): Extension div2007 has not been loaded.';
            return false;
        }

        $languageSubpath = '/Resources/Private/Language/';
        $tt_board_uid = 0;
        $config = [];

        $pageInformation = $request->getAttribute('frontend.page.information');
        $pageId = (int)($pageInformation?->getId() ?? $request->getAttribute('routing')?->getPageId() ?? 0);

        $composite = GeneralUtility::makeInstance(Composite::class);

        // *************************************
        // *** setting configuration values:
        // *************************************
        $composite->setConf($conf);
        $composite->setExtensionKey($extensionKey);
        $composite->setCObj($cObj);
        $composite->setPrefixId($prefixId);
        $composite->setRequest($request);

        $ttboardParams = $request->getParsedBody()[$prefixId]
            ?? $request->getQueryParams()[$prefixId]
            ?? null;

        if (
            is_array($ttboardParams) &&
            isset($ttboardParams['uid']) &&
            $ttboardParams['uid'] !== ''
        ) {
            $tt_board_uid = (int)$ttboardParams['uid'];
        }

        if ($uid) {
            $tt_board_uid = (int)$uid;
        }

        $alternativeLayouts = !empty($conf['alternatingLayouts']) ? (int)$conf['alternatingLayouts'] : 2;
        $composite->setAlternativeLayouts($alternativeLayouts);

        $pid_list = '';
        if (isset($conf['pid_list'])) {
            $pid_list = trim(
                $cObj->stdWrap(
                    (string)$conf['pid_list'],
                    is_array($conf['pid_list.'] ?? null) ? $conf['pid_list.'] : []
                )
            );
        }
        $config['pid_list'] = $pid_list;
        $pid_list = ($pid_list !== '' ? $pid_list : (string)$pageId);

        // pid_list is the pid/list of pids from where to fetch the forum items.
        $composite->setPidList($pid_list);
        $composite->setPid($pageId);

        // page where to go usually
        $pid = !empty($conf['PIDforum']) ? (int)$conf['PIDforum'] : $pageId;
        $composite->setPidForum($pid);

        $allowCaching = !empty($conf['allowCaching']) ? 1 : 0;
        $composite->setAllowCaching($allowCaching);

        $languageObj = GeneralUtility::makeInstance(Localization::class);
        $languageObj->init(
            $extensionKey,
            is_array($conf['_LOCAL_LANG.'] ?? null) ? $conf['_LOCAL_LANG.'] : [],
            $request
        );
        $languageObj->loadLocalLang(
            'EXT:' . $extensionKey . $languageSubpath . 'locallang.xlf',
            false
        );
        $composite->setLanguageObj($languageObj);

        $markerObj = GeneralUtility::makeInstance(Marker::class);
        $markerObj->init($conf);
        $composite->setMarkerObj($markerObj);

        $modelObj = GeneralUtility::makeInstance(TtBoard::class);
        $modelObj->init();
        $composite->setModelObj($modelObj);

        $globalMarkerArray = $markerObj->getGlobalMarkers($cObj, $extensionKey);

        // Template is read
        $templateFile = (string)($conf['templateFile'] ?? '');
        $absoluteFileName = $templateFile !== '' ? GeneralUtility::getFileAbsFileName($templateFile) : '';
        if ($absoluteFileName === '' || !is_file($absoluteFileName)) {
            $content = 'Error in Board Extension (' . $extensionKey . '): Template file "' . htmlspecialchars($templateFile) . '" not found.';
            return false;
        }

        $orig_templateCode = (string)file_get_contents($absoluteFileName);
        $templateService = GeneralUtility::makeInstance(MarkerBasedTemplateService::class);
        $orig_templateCode = $templateService->substituteMarkerArray(
            $orig_templateCode,
            $globalMarkerArray
        );
        $composite->setOrigTemplateCode($orig_templateCode);

        // TypoLink
        $typolink_conf = is_array($conf['typolink.'] ?? null) ? $conf['typolink.'] : [];
        $typolink_conf['parameter.']['current'] = 1;

        if (isset($conf['linkParams']) && is_array($conf['linkParams'])) {
            $additionalParams = (string)($typolink_conf['additionalParams'] ?? '');
            $linkParamArray = [];
            foreach ($conf['linkParams'] as $k => $v) {
                $linkParamArray[] = $k . '=' . $v;
            }
            $additionalParams = ($additionalParams !== '' ? $additionalParams . '&' : '&') . implode('&', $linkParamArray);
            $typolink_conf['additionalParams'] = $additionalParams;
        }

        $typolink_conf['additionalParams'] = $cObj->stdWrap(
            (string)($typolink_conf['additionalParams'] ?? ''),
            is_array($typolink_conf['additionalParams.'] ?? null) ? $typolink_conf['additionalParams.'] : []
        );
        unset($typolink_conf['additionalParams.']);
        $composite->setTypolinkConf($typolink_conf);

        // *************************************
        // *** doing the things...:
        // *************************************

        // If the current record should be displayed.
        $config['displayCurrentRecord'] = $conf['displayCurrentRecord'] ?? '';
        if ($config['displayCurrentRecord']) {
            $config['code'] = 'FORUM';
            $tt_board_uid = (int)($cObj->data['uid'] ?? 0);
        }
        $composite->setConfig($config);
        $composite->setTtBoardUid($tt_board_uid);

        return true;
    }
}
