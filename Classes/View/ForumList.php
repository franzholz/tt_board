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
/**
 *
 * forum list view
 *
 * @author Kasper Skårhøj <kasperYYYY@typo3.com>
 * @author Franz Holzinger <franz@ttproducts.de>
 */
use TYPO3\CMS\Core\Service\MarkerBasedTemplateService;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

use JambageCom\Div2007\Utility\FrontendUtility;

use JambageCom\TtBoard\Domain\Composite;
use JambageCom\TtBoard\Domain\Content;


class ForumList implements SingletonInterface
{
    /**
     * Creates a list of forums or categories depending on theCode
     */
    public function render(
        string $theCode,
        Composite $composite,
        array $linkParams
    ): string|bool {
        $content = '';
        $conf = $composite->getConf();
        $modelObj = $composite->getModelObj();
        $markerObj = $composite->getMarkerObj();
        $languageObj = $composite->getLanguageObj();
        $pageId = $composite->getPid();
        $alternativeLayouts = $composite->getAlternativeLayouts();
        $request = $composite->getRequest();
        $templateService = GeneralUtility::makeInstance(MarkerBasedTemplateService::class);

        $local_cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $forum_cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        if ($request !== null) {
            $local_cObj->setRequest($request);
            $forum_cObj->setRequest($request);
        }
        $local_cObj->setCurrentVal($pageId);
        $forum_cObj->start([], $modelObj->getTablename());

        if (!$composite->getTtBoardUid()) {
            $forumlist = 0; // set to true if this is a list of forums and not categories + forums
            $lConf = [];

            if ($theCode === 'LIST_CATEGORIES') {
                // Config if categories are listed.
                $lConf = is_array($conf['list_categories.'] ?? null) ? $conf['list_categories.'] : [];
            } else {
                $forumlist = 1;
                // Config if forums are listed.
                $lConf = is_array($conf['list_forums.'] ?? null) ? $conf['list_forums.'] : [];
                $lConf['noForums'] = 0;
            }

            $templateCode = $templateService->getSubpart(
                $composite->getOrigTemplateCode(),
                '###TEMPLATE_OVERVIEW###'
            );

            if ($templateCode !== '') {
                $markerArray = [];
                $subpartMarkerArray = [];
                $wrappedSubpartContentArray = [];

                // Getting the specific parts of the template
                $markerObj->getColumnMarkers(
                    $markerArray,
                    $languageObj
                );

                // Getting the icon markers
                $markerObj->getIconMarkers(
                    $markerArray,
                    is_array($conf['icon.'] ?? null) ? $conf['icon.'] : []
                );
                $templateCode = $templateService->substituteMarkerArrayCached(
                    $templateCode,
                    $markerArray,
                    $subpartMarkerArray,
                    $wrappedSubpartContentArray
                );

                // Getting the specific parts of the template
                $categoryHeader = $markerObj->getLayouts(
                    $templateCode,
                    $alternativeLayouts,
                    'CATEGORY'
                );

                $forumHeader = $markerObj->getLayouts(
                    $templateCode,
                    $alternativeLayouts,
                    'FORUM'
                );
                $postHeader = $markerObj->getLayouts(
                    $templateCode,
                    $alternativeLayouts,
                    'POST'
                );
                $subpartContent = '';

                // Getting categories
                $categories = $modelObj->getPagesInPage(
                    $composite->getPidList(),
                    $composite->getContext()
                );
                $c_cat = 0;
                $forums = null;

                foreach ($categories as $catData) {
                    // Getting forums in category
                    if ($forumlist) {
                        $forums = $categories;
                    } else {
                        $forums = $modelObj->getPagesInPage(
                            $catData['uid'],
                            $composite->getContext()
                        );
                    }

                    if (!$forumlist && count($categoryHeader) > 0) {
                        // Rendering category
                        $out = $categoryHeader[$c_cat % count($categoryHeader)];
                        $c_cat++;
                        $local_cObj->start($catData);

                        $markerArray = [];
                        $wrappedSubpartContentArray = [];

                        $markerArray['###CATEGORY_TITLE###'] = $local_cObj->stdWrap(
                            $markerObj->formatStr((string)($catData['title'] ?? '')),
                            is_array($lConf['title_stdWrap.'] ?? null) ? $lConf['title_stdWrap.'] : []
                        );

                        $markerArray['###CATEGORY_DESCRIPTION###'] = $local_cObj->stdWrap(
                            $markerObj->formatStr((string)($catData['subtitle'] ?? '')),
                            is_array($lConf['subtitle_stdWrap.'] ?? null) ? $lConf['subtitle_stdWrap.'] : []
                        );

                        $markerArray['###CATEGORY_FORUMNUMBER###'] = $local_cObj->stdWrap(
                            count($forums),
                            is_array($lConf['count_stdWrap.'] ?? null) ? $lConf['count_stdWrap.'] : []
                        );

                        $pageLink = FrontendUtility::getTypoLink_URL(
                            $composite->getCObj(),
                            $catData['uid'],
                            $linkParams,
                            '',
                            []
                        );
                        $wrappedSubpartContentArray['###LINK###'] = [
                            '<a href="' . htmlspecialchars($pageLink) . '">',
                            '</a>',
                        ];

                        // Substitute
                        $subpartContent .= $templateService->substituteMarkerArrayCached(
                            $out,
                            $markerArray,
                            [],
                            $wrappedSubpartContentArray
                        );
                    }

                                        if (count($forumHeader) > 0 && empty($lConf['noForums'])) {
                        // Rendering forums
                        $c_forum = 0;
                        $contentModel = GeneralUtility::makeInstance(Content::class);

                        foreach ($forums as $forumData) {
                            $contentRow = $contentModel->getRecord($forumData['uid']);
                            $out = $forumHeader[$c_forum % count($forumHeader)];
                            $c_forum++;
                            $forum_cObj->start($forumData, $modelObj->getTablename());

                            $markerArray = [];
                            $wrappedSubpartContentArray = [];

                            $markerArray['###FORUM_TITLE###'] = $forum_cObj->stdWrap(
                                $markerObj->formatStr((string)($forumData['title'] ?? '')),
                                is_array($lConf['forum_title_stdWrap.'] ?? null) ? $lConf['forum_title_stdWrap.'] : []
                            );

                            $markerArray['###FORUM_DESCRIPTION###'] = $forum_cObj->stdWrap(
                                $markerObj->formatStr((string)($forumData['subtitle'] ?? '')),
                                is_array($lConf['forum_description_stdWrap.'] ?? null) ? $lConf['forum_description_stdWrap.'] : []
                            );

                            $pidList = (string)(
                                is_array($contentRow) && !empty($contentRow['pages'])
                                    ? $contentRow['pages']
                                    : $forumData['uid']
                            );

                            $markerArray['###FORUM_POSTS###'] = $forum_cObj->stdWrap(
                                $modelObj->getNumPosts($pidList),
                                is_array($lConf['forum_posts_stdWrap.'] ?? null) ? $lConf['forum_posts_stdWrap.'] : []
                            );
                            $markerArray['###FORUM_THREADS###'] = $forum_cObj->stdWrap(
                                $modelObj->getNumThreads($pidList),
                                is_array($lConf['forum_threads_stdWrap.'] ?? null) ? $lConf['forum_threads_stdWrap.'] : []
                            );

                            // Link to the forum (wrap)
                            $pageLink = FrontendUtility::getTypoLink_URL(
                                $composite->getCObj(),
                                $forumData['uid'],
                                $linkParams,
                                '',
                                []
                            );
                            $wrappedSubpartContentArray['###LINK###'] = [
                                '<a href="' . htmlspecialchars($pageLink) . '">',
                                '</a>',
                            ];

                            // LAST POST:
                            $lastPostInfo = $modelObj->getLastPost($pidList);

                            if (is_array($lastPostInfo) && $lastPostInfo !== []) {
                                $forum_cObj->start($lastPostInfo, $modelObj->getTablename());
                                $recentDate = $modelObj->recentDate($lastPostInfo);

                                $markerArray['###LAST_POST_AUTHOR###'] = $forum_cObj->stdWrap(
                                    $markerObj->formatStr((string)($lastPostInfo['author'] ?? '')),
                                    is_array($lConf['last_post_author_stdWrap.'] ?? null) ? $lConf['last_post_author_stdWrap.'] : []
                                );
                                $markerArray['###LAST_POST_CITY###'] = $local_cObj->stdWrap(
                                    $markerObj->formatStr((string)($lastPostInfo['city'] ?? '')),
                                    is_array($lConf['last_post_city_stdWrap.'] ?? null) ? $lConf['last_post_city_stdWrap.'] : []
                                );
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
                                $overrulePIvars = array_merge(
                                    $linkParams,
                                    ['uid' => $lastPostInfo['uid']]
                                );
                            } else {
                                $markerArray['###LAST_POST_AUTHOR###'] = '';
                                $markerArray['###LAST_POST_CITY###'] = '';
                                $markerArray['###LAST_POST_DATE###'] = '';
                                $markerArray['###LAST_POST_TIME###'] = '';
                                $markerArray['###LAST_POST_AGE###'] = '';
                                $overrulePIvars = $linkParams;
                            }

                            $pageLink = FrontendUtility::getTypoLink_URL(
                                $composite->getCObj(),
                                $contentRow['pid'] ?? 0,
                                $overrulePIvars,
                                '',
                                []
                            );
                            $wrappedSubpartContentArray['###LINK_LAST_POST###'] = [
                                '<a href="' . htmlspecialchars($pageLink) . '">',
                                '</a>',
                            ];

                            // Add result
                            $subpartContent .= $templateService->substituteMarkerArrayCached(
                                $out,
                                $markerArray,
                                [],
                                $wrappedSubpartContentArray
                            );

                                                        // Rendering the most recent posts
                            if (
                                count($postHeader) > 0 &&
                                !empty($lConf['numberOfRecentPosts'])
                            ) {
                                $recentPosts = $modelObj->getMostRecentPosts(
                                    (string)$forumData['uid'],
                                    (int)$lConf['numberOfRecentPosts'],
                                    (int)($lConf['numberOfRecentDays'] ?? 0)
                                );

                                $c_post = 0;
                                foreach ($recentPosts as $recentPost) {
                                    $out = $postHeader[$c_post % count($postHeader)];
                                    $c_post++;
                                    $forum_cObj->start($recentPost, $modelObj->getTablename());

                                    $markerArray = [];
                                    $wrappedSubpartContentArray = [];

                                    $markerArray['###POST_TITLE###'] = $forum_cObj->stdWrap(
                                        $markerObj->formatStr((string)($recentPost['subject'] ?? '')),
                                        is_array($lConf['post_title_stdWrap.'] ?? null) ? $lConf['post_title_stdWrap.'] : []
                                    );
                                    $markerArray['###POST_CONTENT###'] = $markerObj->substituteEmoticons(
                                        $forum_cObj->stdWrap(
                                            $markerObj->formatStr((string)($recentPost['message'] ?? '')),
                                            is_array($lConf['post_content_stdWrap.'] ?? null) ? $lConf['post_content_stdWrap.'] : []
                                        )
                                    );
                                    $markerArray['###POST_REPLIES###'] = $forum_cObj->stdWrap(
                                        $modelObj->getNumReplies(
                                            (string)$recentPost['pid'],
                                            $recentPost['uid']
                                        ),
                                        is_array($lConf['post_replies_stdWrap.'] ?? null) ? $lConf['post_replies_stdWrap.'] : []
                                    );
                                    $markerArray['###POST_AUTHOR###'] = $forum_cObj->stdWrap(
                                        $markerObj->formatStr((string)($recentPost['author'] ?? '')),
                                        is_array($lConf['post_author_stdWrap.'] ?? null) ? $lConf['post_author_stdWrap.'] : []
                                    );

                                    $postRecentDate = $modelObj->recentDate($recentPost);
                                    $markerArray['###POST_DATE###'] = $forum_cObj->stdWrap(
                                        $postRecentDate,
                                        is_array($conf['date_stdWrap.'] ?? null) ? $conf['date_stdWrap.'] : []
                                    );
                                    $markerArray['###POST_TIME###'] = $forum_cObj->stdWrap(
                                        $postRecentDate,
                                        is_array($conf['time_stdWrap.'] ?? null) ? $conf['time_stdWrap.'] : []
                                    );
                                    $markerArray['###POST_AGE###'] = $forum_cObj->stdWrap(
                                        $postRecentDate,
                                        is_array($conf['age_stdWrap.'] ?? null) ? $conf['age_stdWrap.'] : []
                                    );

                                    $overrulePIvars = array_merge(
                                        $linkParams,
                                        ['uid' => $recentPost['uid']]
                                    );
                                    $pageLink = FrontendUtility::getTypoLink_URL(
                                        $composite->getCObj(),
                                        $recentPost['pid'],
                                        $overrulePIvars,
                                        '',
                                        []
                                    );
                                    $wrappedSubpartContentArray['###LINK###'] = [
                                        '<a href="' . htmlspecialchars($pageLink) . '">',
                                        '</a>',
                                    ];

                                    $subpartContent .= $templateService->substituteMarkerArrayCached(
                                        $out,
                                        $markerArray,
                                        [],
                                        $wrappedSubpartContentArray
                                    );
                                }
                            }
                        }
                    }

                    if ($forumlist) {
                        break;
                    }
                }

                // Substitution
                $content = $templateService->substituteSubpart(
                    $templateCode,
                    '###CONTENT###',
                    $subpartContent
                );
            } else {
                $content = false;
                $composite->setErrorMessage(
                    'No template code for ###TEMPLATE_OVERVIEW###'
                );
            }
        }

        return $content;
    }
}
