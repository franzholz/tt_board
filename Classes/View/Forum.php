<?php
declare(strict_types=1);

namespace JambageCom\TtBoard\View;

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

use JambageCom\Div2007\Utility\ControlUtility;
use JambageCom\Div2007\Utility\FrontendUtility;
use JambageCom\Div2007\Utility\MarkerUtility;
use JambageCom\TtBoard\Domain\Composite;
use JambageCom\TtBoard\PageTitle\BoardPageTitleProvider;
use TYPO3\CMS\Core\Service\MarkerBasedTemplateService;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Function library for a forum/board in tree or list style
 *
 * @author Kasper Skårhøj <kasperYYYY@typo3.com>
 * @author Franz Holzinger <franz@ttproducts.de>
 */
class Forum implements SingletonInterface
{
    private readonly BoardPageTitleProvider $titleProvider;

    public function __construct(?BoardPageTitleProvider $titleProvider = null)
    {
        $this->titleProvider = $titleProvider ?? GeneralUtility::makeInstance(BoardPageTitleProvider::class);
    }

    /**
     * Creates the forum display, including listing all items/a single item
     */
    public function render(
        Composite $composite,
        ?object $treeView,
        array $conf,
        string $ref,
        string $theCode,
        array $linkParams,
        int|string $pid
    ): string {
        $content = '';
        $request = $composite->getRequest();

        $local_cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $forum_cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        if ($request !== null) {
            $local_cObj->setRequest($request);
            $forum_cObj->setRequest($request);
        }

        $controlObj = GeneralUtility::makeInstance(ControlUtility::class);
        $templateService = GeneralUtility::makeInstance(MarkerBasedTemplateService::class);

        $recentPosts = [];
        $pointerName = 'pointer';
        $uid = (int)$composite->getTtBoardUid();
        $pageId = $composite->getPid();
        $prefixId = $composite->getPrefixId();
        $searchWord = (string)$controlObj->readGP('sword', $prefixId);
        $markerObj = $composite->getMarkerObj();
        $modelObj = $composite->getModelObj();
        $alternativeLayouts = $composite->getAlternativeLayouts();
        $typolinkConf = $composite->getTypolinkConf();
        $continue = true;

        $local_cObj->start([]);
        $forum_cObj->start([], $modelObj->getTablename());

        if ($theCode === 'THREAD_TREE' && $uid === 0 && $ref === '') {
            $continue = false;
        }

        if (!empty($conf['tree'])) {
            $lConf = is_array($conf['thread_tree.'] ?? null) ? $conf['thread_tree.'] : [];
        } else {
            $lConf = is_array($conf['list_threads.'] ?? null) ? $conf['list_threads.'] : [];
        }

        $limit = (int)($lConf['thread_limit'] ?? 50);
        if ($limit <= 0) {
            $limit = 50;
        }

        if ($continue) {
            $browserConf = [];
            $markerArray = [];
            $subpartMarkerArray = [];
            $wrappedSubpartArray = [];
            $begin_at = 0;

            if (($lConf['browser'] ?? '') === 'div2007') {
                $browseTemplateCode = $templateService->getSubpart(
                    $composite->getOrigTemplateCode(),
                    '###LINK_BROWSE###'
                );

                if ($browseTemplateCode !== '' && is_array($lConf['browser.'] ?? null)) {
                    $browserConf = $lConf['browser.'];
                }

                $addQueryString = [];
                $recordCount = 0;
                $more = 0;
                $useCache = true;

                if ($theCode === 'FORUM') {
                    $recordCount = $modelObj->getNumThreads(
                        $composite->getPidList(),
                        $ref,
                        $searchWord
                    );
                }

                if ($recordCount > $limit) {
                    $more = 1;
                }
                if ($searchWord !== '') {
                    $addQueryString['sword'] = $searchWord;
                    $useCache = false;
                }
                $begin_at = (int)$controlObj->readGP($pointerName, $prefixId) * $limit;
                $piVars = $controlObj->readGP('', $prefixId);
                $markerObj->getBrowserMarkers(
                    $markerArray,
                    $subpartMarkerArray,
                    $wrappedSubpartArray,
                    $local_cObj,
                    $composite->getLanguageObj(),
                    $browserConf,
                    $prefixId,
                    $addQueryString,
                    $recordCount,
                    is_array($piVars) ? $piVars : [],
                    $limit,
                    $more,
                    $pointerName,
                    $begin_at,
                    $useCache
                );
            }

            $templateCode = $templateService->getSubpart(
                $composite->getOrigTemplateCode(),
                '###TEMPLATE_FORUM###'
            );

            if ($templateCode !== '') {
                $markerObj->getColumnMarkers(
                    $markerArray,
                    $composite->getLanguageObj()
                );

                $markerArray['###FORUM_TITLE###'] = $local_cObj->stdWrap(
                    (string)$this->titleProvider->getTitle(),
                    is_array($lConf['forum_title_stdWrap.'] ?? null) ? $lConf['forum_title_stdWrap.'] : []
                );

                $templateCode = $templateService->substituteMarkerArrayCached(
                    $templateCode,
                    $markerArray,
                    $subpartMarkerArray,
                    $wrappedSubpartArray
                );

                $postHeader = $markerObj->getLayouts(
                    $templateCode,
                    $alternativeLayouts,
                    'POST'
                );
                $postHeader_active = $markerObj->getLayouts(
                    $templateCode,
                    1,
                    'POST_ACTIVE'
                );

                                if ($theCode === 'THREAD_TREE' && $uid > 0) {
                    $parentUid = $uid;
                    $rootParent = $modelObj->getRootParent($uid, $ref);
                    if (is_array($rootParent)) {
                        $parentUid = (int)$rootParent['uid'];
                    }

                    $recentPosts = $modelObj->getSingleThread(
                        $parentUid,
                        $ref,
                        1
                    );
                } else {
                    $recentPosts = $modelObj->getThreads(
                        $composite->getPidList(),
                        $ref,
                        !empty($conf['tree']),
                        (string)$limit,
                        $begin_at,
                        (string)$controlObj->readGP('sword', $prefixId),
                        false
                    );
                }

                if (is_object($treeView)) {
                    $treeView->addTreeIcons($recentPosts);
                }

                $c_post = 0;
                $subpartArray = [];
                $tagArray = MarkerUtility::getTags($templateCode);
                $postHeaderCount = is_array($postHeader) ? count($postHeader) : 0;

                if ($postHeaderCount > 0 && is_array($recentPosts)) {
                    foreach ($recentPosts as $recentPost) {
                        $out = $postHeader[$c_post % $postHeaderCount];

                        if ((int)($recentPost['uid'] ?? 0) === $uid && !empty($postHeader_active[0])) {
                            $out = $postHeader_active[0];
                        }
                        $c_post++;
                        $forum_cObj->start($recentPost);

                        $markerArray = [];
                        $wrappedSubpartArray = [];

                        $markerObj->getRowMarkerArray(
                            $markerArray,
                            $modelObj,
                            $recentPost,
                            'POST',
                            $tagArray,
                            $lConf
                        );

                        // Link to the post
                        $linkParams[$prefixId . '[uid]'] = $recentPost['uid'];
                        $url = FrontendUtility::getTypoLink_URL(
                            $local_cObj,
                            $pid,
                            $linkParams,
                            '',
                            []
                        );
                        $wrappedSubpartArray['###LINK###'] = [
                            '<a href="' . htmlspecialchars($url) . '">',
                            '</a>',
                        ];

                        // Last post processing
                        $lastPostInfo = $modelObj->getLastPostInThread(
                            $recentPost['pid'],
                            $recentPost['uid'],
                            $ref
                        );
                        if (!$lastPostInfo) {
                            $lastPostInfo = $recentPost;
                        }

                        $forum_cObj->start($lastPostInfo);
                        $recentDate = $modelObj->recentDate($lastPostInfo);
                        $markerArray['###LAST_POST_DATE###'] = $forum_cObj->stdWrap(
                            $recentDate,
                            is_array($conf['date_stdWrap.'] ?? null) ? $conf['date_stdWrap.'] : []
                        );
                        $markerArray['###LAST_POST_TIME###'] = $forum_cObj->stdWrap(
                            $recentDate,
                            is_array($conf['time_stdWrap.'] ?? null) ? $conf['time_stdWrap.'] : []
                        );
                        $markerArray['###LAST_POST_AGE###'] = $forum_cObj->stdWrap(
                            $recentDate,
                            is_array($conf['age_stdWrap.'] ?? null) ? $conf['age_stdWrap.'] : []
                        );
                        $markerArray['###LAST_POST_AUTHOR###'] = $forum_cObj->stdWrap(
                            $markerObj->formatStr((string)($lastPostInfo['author'] ?? '')),
                            is_array($lConf['last_post_author_stdWrap.'] ?? null) ? $lConf['last_post_author_stdWrap.'] : []
                        );
                        $markerArray['###LAST_POST_CITY###'] = $forum_cObj->stdWrap(
                            $markerObj->formatStr((string)($lastPostInfo['city'] ?? '')),
                            is_array($lConf['last_post_city_stdWrap.'] ?? null) ? $lConf['last_post_city_stdWrap.'] : []
                        );

                        // Link to the last post
                        $linkParams[$prefixId . '[uid]'] = $lastPostInfo['uid'];
                        $url = FrontendUtility::getTypoLink_URL(
                            $local_cObj,
                            $pid,
                            $linkParams,
                            '',
                            []
                        );
                        $wrappedSubpartArray['###LINK_LAST_POST###'] = [
                            '<a href="' . htmlspecialchars($url) . '">',
                            '</a>',
                        ];

                        $subpartArray[$recentDate . sprintf('%010d', (int)($recentPost['uid'] ?? 0))] =
                            $templateService->substituteMarkerArrayCached(
                                $out,
                                $markerArray,
                                [],
                                $wrappedSubpartArray
                            );
                    }
                }

                if (empty($conf['tree'])) {
                    krsort($subpartArray);
                }

                // Substitution
                $markerArray = [];
                $subpartContentArray = [];
                $markerArray['###SEARCH_NAME###'] = $prefixId . '[sword]';
                $markerArray['###SEARCH_WORD###'] = (string)$controlObj->readGP('sword', $prefixId);

                // Set FORM_URL
                $local_cObj->setCurrentVal($pageId);
                $temp_conf = $typolinkConf;
                $temp_conf['no_cache'] = 1;
                $markerArray['###FORM_URL###'] = $local_cObj->typoLink_URL($temp_conf);
                $subpartContent = implode('', $subpartArray);

                // Substitute CONTENT-subpart
                $subpartContentArray['###CONTENT###'] = $subpartContent;
                $content = $templateService->substituteMarkerArrayCached(
                    $templateCode,
                    $markerArray,
                    $subpartContentArray
                );
            }
        }

        return $content;
    }
}
