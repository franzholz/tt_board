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

use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Service\MarkerBasedTemplateService;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\PathUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

use JambageCom\Div2007\Base\BrowserBase;
use JambageCom\Div2007\Base\TranslationBase;
use JambageCom\Div2007\Utility\ExtensionUtility;
use JambageCom\Div2007\Utility\BrowserUtility;

/**
 * Part of the tt_board (Message Board) extension.
 *
 * marker functions
 *
 * @author Franz Holzinger <franz@ttproducts.de>
 */
class Marker
{
    protected array $conf = [];
    protected int $dontParseContent = 0;

    /**
     * Initializes the marker object
     */
    public function init(array $conf): void
    {
        $this->setConf($conf);
        $this->dontParseContent = (int)($conf['dontParseContent'] ?? 0);
    }

    public function setConf(array $conf): void
    {
        $this->conf = $conf;
    }

    public function getConf(): array
    {
        return $this->conf;
    }

    protected function createContentObjectRenderer(?ContentObjectRenderer $sourceCObj = null): ContentObjectRenderer
    {
        $local_cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);
        $request = $sourceCObj?->getRequest() ?? ($GLOBALS['TYPO3_REQUEST'] ?? null);
        if ($request !== null) {
            $local_cObj->setRequest($request);
        }
        return $local_cObj;
    }

    /**
     * Getting the global markers
     */
    public function getGlobalMarkers(ContentObjectRenderer $cObj, string $extensionKey): array
    {
        $markerArray = [];
        $conf = $this->getConf();

        // globally substituted markers, fonts and colors
        $splitMark = md5(microtime());
        for ($i = 1; $i <= 3; ++$i) {
            $wrapped = explode(
                $splitMark,
                $cObj->stdWrap(
                    $splitMark,
                    is_array($conf['wrap' . $i . '.'] ?? null) ? $conf['wrap' . $i . '.'] : []
                )
            );
            $markerArray['###GW' . $i . 'B###'] = $wrapped[0] ?? '';
            $markerArray['###GW' . $i . 'E###'] = $wrapped[1] ?? '';
        }

        for ($i = 1; $i <= 4; ++$i) {
            $markerArray['###GC' . $i . '###'] = $cObj->stdWrap(
                (string)($conf['color' . $i] ?? ''),
                is_array($conf['color' . $i . '.'] ?? null) ? $conf['color' . $i . '.'] : []
            );
        }

        $markerArray['###PATH###'] = '/' . ltrim(
            PathUtility::stripPathSitePrefix(
                ExtensionManagementUtility::extPath($extensionKey)
            ),
            '/'
        );

        if (is_array($conf['marks.'] ?? null)) {
            foreach ($conf['marks.'] as $key => $value) {
                if (!str_ends_with((string)$key, '.')) {
                    $markerArray['###' . $key . '###'] = $value;
                }
            }
        }

        // Call all addGlobalMarkers hooks at the end of this method
        if (
            isset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF'][$extensionKey]['addGlobalMarkers']) &&
            is_array($GLOBALS['TYPO3_CONF_VARS']['EXTCONF'][$extensionKey]['addGlobalMarkers'])
        ) {
            foreach ($GLOBALS['TYPO3_CONF_VARS']['EXTCONF'][$extensionKey]['addGlobalMarkers'] as $classRef) {
                $hookObj = GeneralUtility::makeInstance($classRef);
                if (method_exists($hookObj, 'addGlobalMarkers')) {
                    $hookObj->addGlobalMarkers($markerArray);
                }
            }
        }

        return $markerArray;
    }

    public function getRowMarkerArray(
        array &$markerArray,
        object $modelObj,
        array $row,
        string $markerKey,
        array $tagArray,
        array $lConf
    ): void {
        $conf = $this->getConf();
        $local_cObj = $this->createContentObjectRenderer();
        $local_cObj->start(
            $row,
            $modelObj->getTablename()
        );

        if (isset($tagArray['POST_THREAD_CODE'])) {
            $markerArray['###POST_THREAD_CODE###'] = $local_cObj->stdWrap(
                (string)($row['treeIcons'] ?? ''),
                is_array($lConf['post_thread_code_stdWrap.'] ?? null) ? $lConf['post_thread_code_stdWrap.'] : []
            );
        }

        if (isset($tagArray['POST_TITLE'])) {
            $markerArray['###POST_TITLE###'] = $local_cObj->stdWrap(
                $this->formatStr((string)($row['subject'] ?? '')),
                is_array($lConf['post_title_stdWrap.'] ?? null) ? $lConf['post_title_stdWrap.'] : []
            );
        }

        if (isset($tagArray['POST_CONTENT'])) {
            $markerArray['###POST_CONTENT###'] = $this->substituteEmoticons(
                $local_cObj->stdWrap(
                    $this->formatStr((string)($row['message'] ?? '')),
                    is_array($lConf['post_content_stdWrap.'] ?? null) ? $lConf['post_content_stdWrap.'] : []
                )
            );
        }

        if (isset($tagArray['POST_REPLIES'])) {
            $markerArray['###POST_REPLIES###'] = $local_cObj->stdWrap(
                $modelObj->getNumReplies(
                    (string)($row['pid'] ?? ''),
                    $row['uid'] ?? 0
                ),
                is_array($lConf['post_replies_stdWrap.'] ?? null) ? $lConf['post_replies_stdWrap.'] : []
            );
        }

        if (isset($tagArray['POST_AUTHOR'])) {
            $markerArray['###POST_AUTHOR###'] = $local_cObj->stdWrap(
                $this->formatStr((string)($row['author'] ?? '')),
                is_array($lConf['post_author_stdWrap.'] ?? null) ? $lConf['post_author_stdWrap.'] : []
            );
        }

        if (isset($tagArray['POST_CITY'])) {
            $markerArray['###POST_CITY###'] = $local_cObj->stdWrap(
                $this->formatStr((string)($row['city'] ?? '')),
                is_array($lConf['post_city_stdWrap.'] ?? null) ? $lConf['post_city_stdWrap.'] : []
            );
        }

        if (isset($tagArray['POST_AUTHOR_EMAIL'])) {
            $markerArray['###POST_AUTHOR_EMAIL###'] = htmlspecialchars((string)($row['email'] ?? ''));
        }

        $recentDate = $modelObj->recentDate($row);

        if (isset($tagArray['POST_DATE'])) {
            $markerArray['###POST_DATE###'] = $local_cObj->stdWrap(
                $recentDate,
                is_array($conf['date_stdWrap.'] ?? null) ? $conf['date_stdWrap.'] : []
            );
        }

        if (isset($tagArray['POST_TIME'])) {
            $markerArray['###POST_TIME###'] = $local_cObj->stdWrap(
                $recentDate,
                is_array($conf['time_stdWrap.'] ?? null) ? $conf['time_stdWrap.'] : []
            );
        }

        if (isset($tagArray['POST_AGE'])) {
            $markerArray['###POST_AGE###'] = $local_cObj->stdWrap(
                $recentDate,
                is_array($conf['age_stdWrap.'] ?? null) ? $conf['age_stdWrap.'] : []
            );
        }
    }

    public function getColumnMarkers(array &$markerArray, object $languageObj): void
    {
        $locallang = $languageObj->getLocallang();
        $typo3Version = GeneralUtility::makeInstance(Typo3Version::class);

        if ($typo3Version->getMajorVersion() >= 14) {
            $currentLangKey = (string)$languageObj->getLocalLangKey();
            $languages = array_unique(array_filter([
                $currentLangKey,
                TranslationBase::EN_LANGUAGE,
                TranslationBase::DEFAULT_LANGUAGE,
            ]));

            if (is_array($locallang)) {
                foreach ($languages as $language) {
                    if (isset($locallang[$language]) && is_array($locallang[$language])) {
                        foreach ($locallang[$language] as $key => $value) {
                            if (stripos((string)$key, 'board') === 0) {
                                $markerName = '###' . strtoupper((string)$key) . '###';
                                if (!isset($markerArray[$markerName])) {
                                    $text = (string)$languageObj->getLabel((string)$key);
                                    $markerArray[$markerName] = htmlspecialchars($text);
                                }
                            }
                        }
                    }
                }
            }
        } else {
            $languages = [TranslationBase::DEFAULT_LANGUAGE, TranslationBase::EN_LANGUAGE];

            foreach ($languages as $language) {
                if (
                    isset($locallang[$language]) &&
                    is_array($locallang[$language])
                ) {
                    foreach ($locallang[$language] as $key => $langArray) {
                        if (strpos((string)$key, 'board') === 0) {
                            $text = (string)$languageObj->getLabel((string)$key);
                            $markerArray['###' . strtoupper((string)$key) . '###'] = htmlspecialchars($text);
                        }
                    }
                }
            }
        }

        $markerArray['###BUTTON_SEARCH###'] = (string)$languageObj->getLabel('button_search');
    }

    public function getIconMarkers(array &$markerArray, array $iconConfig): void
    {
        $local_cObj = $this->createContentObjectRenderer();

        foreach ($iconConfig as $type => $renderType) {
            if (str_contains((string)$type, '.')) {
                continue;
            }
            $config = is_array($iconConfig[$type . '.'] ?? null) ? $iconConfig[$type . '.'] : [];
            if (!empty($config['file']) && str_starts_with((string)$config['file'], 'EXT:')) {
                $config['file'] = PathUtility::getPublicResourceWebPath((string)$config['file']);
            }
            $contentObject = $local_cObj->getContentObject((string)$renderType);
            if ($contentObject !== null) {
                $imageHtml = $contentObject->render($config);
                $imageHtml = preg_replace(
                    '/src="(?!\/|https?:\/\/)/i',
                    'src="/',
                    $imageHtml
                ) ?? $imageHtml;
            } else {
                $imageHtml = '';
            }
            $markerArray['###IMAGE_' . strtoupper((string)$type) . '###'] = $imageHtml;
        }
    }

    /**
     * Returns alternating layouts
     */
    public function getLayouts(string $templateCode, int|string $alternativeLayouts, string $marker): array
    {
        $templateService = GeneralUtility::makeInstance(MarkerBasedTemplateService::class);
        $out = [];
        $count = (int)$alternativeLayouts;

        for ($a = 0; $a < $count; $a++) {
            $m = '###' . $marker . ($a ? '_' . $a : '') . '###';
            if (str_contains($templateCode, $m)) {
                $out[] = $templateService->getSubpart($templateCode, $m);
            } else {
                break;
            }
        }
        return $out;
    }

    /**
     * Format string with nl2br and htmlspecialchars()
     */
    public function formatStr(string $str): string
    {
        if (!$this->dontParseContent) {
            return nl2br(htmlspecialchars($str));
        }
        return $str;
    }

    /**
     * Emoticons substitution
     */
    public function substituteEmoticons(string $str): string
    {
        $conf = $this->getConf();

        if (
            !empty($conf['emoticons']) &&
            is_array($conf['emoticons.'] ?? null) &&
            is_array($conf['emoticons.']['substitute.'] ?? null) &&
            isset($conf['emoticons.']['path']) &&
            isset($conf['emoticons.']['icon']) &&
            is_array($conf['emoticons.']['icon.'] ?? null)
        ) {
            $local_cObj = $this->createContentObjectRenderer();
            $image = $conf['emoticons.']['icon.'];
            $contentObject = $local_cObj->getContentObject((string)$conf['emoticons.']['icon']);

            if ($contentObject !== null) {
                foreach ($conf['emoticons.']['substitute.'] as $substitute) {
                    if (
                        is_array($substitute) &&
                        isset($substitute['source']) &&
                        isset($substitute['destination'])
                    ) {
                        $source = (string)$substitute['source'];
                        $file = (string)$conf['emoticons.']['path'] . (string)$substitute['destination'];
                        if (str_starts_with($file, 'EXT:')) {
                            $file = PathUtility::getPublicResourceWebPath($file);
                        }
                        $image['file'] = $file;
                        $destination = $contentObject->render($image);
                        $destination = preg_replace(
                            '/src="(?!\/|https?:\/\/)/i',
                            'src="/',
                            $destination
                        ) ?? $destination;
                        $str = str_replace($source, $destination, $str);
                    }
                }
            }
        }
        return $str;
    }

    public function getBrowserObj(
        array $conf,
        array $browserConf,
        int $recordCount,
        array $piVars,
        int $limit,
        int $maxPages
    ): BrowserBase {
        $bShowFirstLast = isset($browserConf['showFirstLast']) ? (bool)$browserConf['showFirstLast'] : true;

        $pagefloat = 0;
        $imageArray = [];
        $imageActiveArray = [];
        $browseObj = GeneralUtility::makeInstance(BrowserBase::class);
        $browseObj->init(
            $conf,
            $piVars,
            [],
            false,
            false,
            $recordCount,
            $limit,
            $maxPages,
            $bShowFirstLast,
            false,
            $pagefloat,
            $imageArray,
            $imageActiveArray
        );

        return $browseObj;
    }

    public function getBrowserMarkers(
        array &$markerArray,
        array &$subpartArray,
        array &$wrappedSubpartArray,
        ContentObjectRenderer $cObj,
        object $languageObj,
        array|string $browserConf,
        string $prefixId,
        array $addQueryString,
        int $recordCount,
        array $piVars,
        int $limit,
        int|bool $more,
        string $pointerName,
        int $begin_at,
        bool $useCache
    ): void {
        $browserConfArray = is_array($browserConf) ? $browserConf : [];
        $browseObj = $this->getBrowserObj(
            $this->getConf(),
            $browserConfArray,
            $recordCount,
            $piVars,
            $limit,
            1000
        );

        $splitMark = md5(microtime());

        if ($more) {
            $next = ($begin_at + $limit > $recordCount)
                ? $recordCount - $limit
                : $begin_at + $limit;
            $addQueryString[$pointerName] = (int)($next / $limit);
            $tempUrl = BrowserUtility::linkTPKeepCtrlVars(
                $browseObj,
                $cObj,
                $prefixId,
                $splitMark,
                $addQueryString,
                $useCache
            );

            $wrappedSubpartArray['###LINK_NEXT###'] = explode($splitMark, $tempUrl);
        } else {
            $subpartArray['###LINK_NEXT###'] = '';
        }

        if ($begin_at > 0) {
            $prev = max(0, $begin_at - $limit);
            $addQueryString[$pointerName] = (int)($prev / $limit);
            $tempUrl = BrowserUtility::linkTPKeepCtrlVars(
                $browseObj,
                $cObj,
                $prefixId,
                $splitMark,
                $addQueryString,
                $useCache
            );

            $wrappedSubpartArray['###LINK_PREV###'] = explode($splitMark, $tempUrl);
        } else {
            $subpartArray['###LINK_PREV###'] = '';
        }

        $markerArray['###BROWSE_LINKS###'] = '';

        if ($recordCount > $limit) {
            if (is_array($browserConf)) {
                $wrappedSubpartArray['###LINK_BROWSE###'] = ['', ''];

                $markerArray['###BROWSE_LINKS###'] = BrowserUtility::render(
                    $browseObj,
                    $languageObj,
                    $cObj,
                    $prefixId,
                    true,
                    1,
                    '',
                    $browserConf,
                    $pointerName,
                    true,
                    $addQueryString
                );
            }
            $markerArray['###CURRENT_PAGE###'] = (string)(int)($begin_at / $limit + 1);
            $markerArray['###TOTAL_PAGES###'] = (string)(int)ceil($recordCount / $limit);
        } else {
            $subpartArray['###LINK_BROWSE###'] = '';
            $markerArray['###CURRENT_PAGE###'] = '1';
            $markerArray['###TOTAL_PAGES###'] = '1';
        }
    }
}
