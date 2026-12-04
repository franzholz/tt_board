<?php
declare(strict_types=1);

namespace JambageCom\TtBoard\View;

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Service\MarkerBasedTemplateService;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

use JambageCom\Div2007\Utility\FrontendUtility;
use JambageCom\Div2007\Utility\MarkerUtility;

use JambageCom\TtBoard\Domain\Composite;
use JambageCom\TtBoard\PageTitle\BoardPageTitleProvider;

/**
 * Function library for a forum thread
 */
class ForumThread implements SingletonInterface
{
    protected readonly PageRenderer $pageRenderer;
    private readonly BoardPageTitleProvider $titleProvider;

    public function __construct(
        ?PageRenderer $pageRenderer = null,
        ?BoardPageTitleProvider $titleProvider = null,
    ) {
        $this->pageRenderer = $pageRenderer ?? GeneralUtility::makeInstance(PageRenderer::class);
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
        $local_cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $templateService = GeneralUtility::makeInstance(MarkerBasedTemplateService::class);
        $recentPosts = [];
        $languageObj = $composite->getLanguageObj();
        $markerObj = $composite->getMarkerObj();
        $modelObj = $composite->getModelObj();
        $uid = (int)$composite->getTtBoardUid();
        $pid_list = $composite->getPidList();
        $orig_templateCode = $composite->getOrigTemplateCode();
        $alternativeLayouts = $composite->getAlternativeLayouts();
        $prefixId = $composite->getPrefixId();
        $typolinkConf = $composite->getTypolinkConf();
        $request = $composite->getRequest();

        if ($request !== null) {
            $local_cObj->setRequest($request);
        }

        $lConf = is_array($conf['view_thread.'] ?? null) ? $conf['view_thread.'] : [];
        $subpart = '###TEMPLATE_THREAD###';
        $templateCode = $templateService->getSubpart(
            $orig_templateCode,
            $subpart
        );

        if ($templateCode !== '') {
            $markerArray = [];
            $subpartMarkerArray = [];
            $wrappedSubpartArray = [];

            $markerObj->getColumnMarkers(
                $markerArray,
                $languageObj
            );

            $templateCode = $templateService->substituteMarkerArrayCached(
                $templateCode,
                $markerArray,
                $subpartMarkerArray,
                $wrappedSubpartArray
            );

            $rootParent = $modelObj->getRootParent($uid, $ref);
            $threadRootUid = $uid;
            $crdate = 0;

            if (is_array($rootParent) && !empty($rootParent['uid'])) {
                $threadRootUid = (int)$rootParent['uid'];
                $crdate = (int)($rootParent['crdate'] ?? 0);
            } else {
                $row = $modelObj->getCurrentPost($uid, $ref);
                if (is_array($row)) {
                    $crdate = (int)($row['crdate'] ?? 0);
                }
            }

            $wholeThread = $modelObj->getSingleThread($threadRootUid, $ref, 1, true);

            if (is_object($treeView)) {
                $treeView->addTreeIcons($wholeThread);
            }

            if (!empty($lConf['single'])) {
                foreach ($wholeThread as $recentP) {
                    if ((int)($recentP['uid'] ?? 0) === $uid) {
                        $recentPosts[] = $recentP;
                        break;
                    }
                }
            } else {
                $recentPosts = $wholeThread;
            }

            $thread = [
                'next' => $modelObj->getThreadRoot($pid_list, $crdate),
                'prev' => $modelObj->getThreadRoot($pid_list, $crdate, 'prev'),
            ];
            $subpartContent = '';

            $markerArray = [];
            $subpartArray = [];
            $wrappedSubpartArray = [];

            $markerArray['###FORUM_TITLE###'] = $local_cObj->stdWrap(
                (string)$this->titleProvider->getTitle(),
                is_array($conf['forum_title_stdWrap.'] ?? null) ? $conf['forum_title_stdWrap.'] : []
            );

            // Link back to forum
            $local_cObj->setCurrentVal($pid);
            $separator = md5(microtime());
            $wrappedSubpartArray['###LINK_BACK_TO_FORUM###'] = explode(
                $separator,
                $local_cObj->typoLink($separator, $typolinkConf)
            );

            $destinations = ['prev', 'next'];
            foreach ($destinations as $destination) {
                $destinationUid = 0;
                if (
                    is_array($thread[$destination] ?? null) &&
                    !empty($thread[$destination]['uid'])
                ) {
                    $destinationUid = (int)$thread[$destination]['uid'];
                }

                if ($destinationUid > 0) {
                    // Link to previous or next thread
                    $linkParams[$prefixId . '[uid]'] = $destinationUid;
                    $url = FrontendUtility::getTypoLink_URL(
                        $local_cObj,
                        $pid,
                        $linkParams,
                        '',
                        []
                    );
                    $wrappedSubpartArray['###LINK_' . strtoupper($destination) . '_THREAD###'] = [
                        '<a href="' . htmlspecialchars($url) . '">',
                        '</a>',
                    ];
                } else {
                    $subpartArray['###LINK_' . strtoupper($destination) . '_THREAD###'] = '';
                }
            }

            if (is_array($rootParent) && !empty($rootParent['uid'])) {
                // Link to first post
                $linkParams[$prefixId . '[uid]'] = $rootParent['uid'];
                $url = FrontendUtility::getTypoLink_URL(
                    $local_cObj,
                    $pid,
                    $linkParams,
                    '',
                    []
                );
                $wrappedSubpartArray['###LINK_FIRST_POST###'] = [
                    '<a href="' . htmlspecialchars($url) . '">',
                    '</a>',
                ];
            } else {
                $subpartArray['###LINK_FIRST_POST###'] = '';
            }

            // Substitute
            $templateCode = $templateService->substituteMarkerArrayCached(
                $templateCode,
                $markerArray,
                $subpartArray,
                $wrappedSubpartArray
            );

            // Getting subpart for items
            $postHeader = $markerObj->getLayouts(
                $templateCode,
                $alternativeLayouts,
                'POST'
            );
            $postHeaderCount = is_array($postHeader) ? count($postHeader) : 0;
            $c_post = 0;
            $indexedTitle = '';
            $tagArray = MarkerUtility::getTags($templateCode);

            if ($postHeaderCount > 0 && is_array($recentPosts)) {
                foreach ($recentPosts as $recentPost) {
                    $out = $postHeader[$c_post % $postHeaderCount];
                    $c_post++;

                    if (
                        $indexedTitle === '' &&
                        isset($recentPost['subject']) &&
                        trim((string)$recentPost['subject']) !== ''
                    ) {
                        $indexedTitle = trim((string)$recentPost['subject']);
                    }

                    $markerArray = [];
                    $subpartMarkerArray = [];
                    $wrappedSubpartArray = [];

                    $markerObj->getRowMarkerArray(
                        $markerArray,
                        $modelObj,
                        $recentPost,
                        'POST',
                        $tagArray,
                        $conf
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

                    foreach ($destinations as $destination) {
                        $destinationUid = 0;
                        if (!empty($recentPost[$destination . 'Uid'])) {
                            $destinationUid = (int)$recentPost[$destination . 'Uid'];
                        } elseif (
                            is_array($thread[$destination] ?? null) &&
                            !empty($thread[$destination]['uid'])
                        ) {
                            $destinationUid = (int)$thread[$destination]['uid'];
                        }

                        if ($destinationUid > 0) {
                            // Link to the previous or next post/thread
                            $linkParams[$prefixId . '[uid]'] = $destinationUid;
                            $url = FrontendUtility::getTypoLink_URL(
                                $local_cObj,
                                $pid,
                                $linkParams,
                                '',
                                []
                            );
                            $wrappedSubpartArray['###LINK_' . strtoupper($destination) . '_POST###'] = [
                                '<a href="' . htmlspecialchars($url) . '">',
                                '</a>',
                            ];
                        } else {
                            $subpartMarkerArray['###LINK_' . strtoupper($destination) . '_POST###'] = '';
                        }
                    }

                    // Substitute
                    $subpartContent .= $templateService->substituteMarkerArrayCached(
                        $out,
                        $markerArray,
                        $subpartMarkerArray,
                        $wrappedSubpartArray
                    );
                }
            }

            if ($indexedTitle !== '') {
                $this->pageRenderer->setTitle($indexedTitle);
            }

            // Substitution
            $content = $templateService->substituteSubpart(
                $templateCode,
                '###CONTENT###',
                $subpartContent
            );
        } else {
            debug('No template subpart for thread view: ###TEMPLATE_THREAD###'); // keep this
        }

        return $content;
    }
}
