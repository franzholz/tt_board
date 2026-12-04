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

use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use JambageCom\Div2007\Captcha\CaptchaManager;
use JambageCom\Div2007\Utility\FrontendUtility;
use JambageCom\Div2007\Utility\HtmlUtility;
use JambageCom\TtBoard\Api\Api;
use JambageCom\TtBoard\Constants\Field;
use JambageCom\TtBoard\Domain\Composite;
use JambageCom\TtBoard\SessionHandler\SessionHandler;

/**
 * Display of a post form
 *
 * @author Kasper Skårhøj <kasperYYYY@typo3.com>
 * @author Franz Holzinger <franz@ttproducts.de>
 */
class Form implements SingletonInterface
{
    public function getPrivacyJavaScript(string $checkId, string $buttonId): string
    {
        return '
function addListeners() {
    var checkElement = document.getElementById("' . $checkId . '");
    var buttonElement = document.getElementById("' . $buttonId . '");
    if (!checkElement || !buttonElement) {
        return;
    }
    function enableSubmitButtonFunc() {
        buttonElement.disabled = !this.checked;
    }
    if (window.addEventListener) {
        checkElement.addEventListener("click", enableSubmitButtonFunc, false);
    } else if (window.attachEvent) {
        checkElement.attachEvent("onclick", enableSubmitButtonFunc);
    }
}
window.addEventListener("load", addListeners);
        ';
    }

    /**
     * Creates a post form for a forum
     */
    public function render(
        ContentObjectRenderer $cObj,
        string $theCode,
        int|string $pid,
        string $ref,
        array $linkParams,
        Composite $composite
    ): string {
        $content = '';
        $session = GeneralUtility::makeInstance(SessionHandler::class);
        $currentSessionData = $session->getSessionData();
        $request = $composite->getRequest() ?? $cObj->getRequest();
        $boardData = is_array($request->getAttribute('boardData')) ? $request->getAttribute('boardData') : [];
        $errorOut = '';

        if (
            !empty($currentSessionData['error-title']) &&
            !empty($currentSessionData['error-message'])
        ) {
            $errorOut =
'<div class="typo3-error-page-container">
    <h1 class="typo3-error-page-title">' . $currentSessionData['error-title'] . '</h1>
    <p class="typo3-error-page-message">' . $currentSessionData['error-message'] . '</p>
</div>';
        }

        $sessionData = [];
        $conf = $composite->getConf();
        $modelObj = $composite->getModelObj();
        $languageObj = $composite->getLanguageObj();
        $langKey = $languageObj->getLocalLangKey();
        $uid = $composite->getTtBoardUid();
        $pageId = $composite->getPid();
        $xhtmlFix = HtmlUtility::determineXhtmlFix();
        $useXhtml = HtmlUtility::useXHTML();
        $idPrefix = 'mailform';
        $extensionKey = $composite->getExtensionKey();
        $table = 'tt_board';
        $spamWord = '';
        $cssPrefix = 'tx-ttboard-';
        $notify = [];
        $wordCaptcha = '';
        $row = null;
        $content .= $errorOut;

        $api = GeneralUtility::makeInstance(Api::class);
        $context = $composite->getContext();
        $feUser = $request->getAttribute('frontend.user');
        $feUserRecord = is_array($feUser?->user ?? null) ? $feUser->user : null;

        if (
            $errorOut === '' &&
            !isset($boardData['error']) &&
            isset($boardData['row']) &&
            is_array($boardData['row'])
        ) {
            $content .= $languageObj->getLabel('post.thanks');
        }

        if ($modelObj->isAllowed($conf['memberOfGroups'] ?? '', $feUserRecord)) {
            $parent = 0; // This is the parent item for the form. If this is set, then the form is a reply and not a new post.
            $feuserLoggedIn = $api->isSystemLoginUser($context);

            // Find parent, if any
            if ($uid || $ref !== '') {
                if (!empty($conf['tree'])) {
                    $parent = $uid;
                }
                $row = $modelObj->getRootParent($uid, $ref);

                if (!$row) {
                    $row = $modelObj->getCurrentPost($uid, $ref);
                }

                if (is_array($row)) {
                    if (empty($conf['tree'])) {
                        $parent = $row['uid'];
                    }

                    $wholeThread = $modelObj->getSingleThread(
                        $row['uid'],
                        $ref,
                        1,
                        false
                    );

                    foreach ($wholeThread as $recordP) {
                        if (!empty($recordP['email'])) {
                            $index = md5(trim(strtolower((string)$recordP['email'])));
                            if (!empty($recordP['notify_me'])) {
                                $notify[$index] = trim((string)$recordP['email']);
                            } elseif (isset($notify[$index])) {
                                unset($notify[$index]);
                            }
                        }
                    }
                }
            }

                        // Get the render-code
            $lConf = is_array($conf['postform.'] ?? null) ? $conf['postform.'] : [];

            $setupArray = [
                '10' => 'subject',
                '20' => 'message',
                '30' => 'author',
                '40' => 'email',
                '50' => 'notify_me',
                '300' => 'post_reply',
            ];

            $modEmail = (string)($conf['moderatorEmail'] ?? '');

            if (!$parent && isset($conf['postform_newThread.'])) {
                $lConf = is_array($conf['postform_newThread.']) && $conf['postform_newThread.'] !== []
                    ? $conf['postform_newThread.']
                    : $lConf;
                $modEmail = !empty($conf['moderatorEmail_newThread'])
                    ? (string)$conf['moderatorEmail_newThread']
                    : $modEmail;
                $setupArray['300'] = 'post_new';
            }

            if (!isset($lConf['params.']) || !is_array($lConf['params.'])) {
                $lConf['params.'] = [];
            }

            if ($modEmail !== '') {
                $modEmailList = GeneralUtility::trimExplode(',', $modEmail, true);
                foreach ($modEmailList as $modEmail_s) {
                    $notify[md5(strtolower($modEmail_s))] = $modEmail_s;
                }
            }

            if (
                $theCode === 'POSTFORM' ||
                ($theCode === 'POSTFORM_REPLY' && $parent) ||
                ($theCode === 'POSTFORM_THREAD' && !$parent)
            ) {
                $origRow = [];
                $wrongCaptcha = false;

                if (
                    isset($boardData['error']) &&
                    is_array($boardData['error']) &&
                    isset($boardData['word'])
                ) {
                    if (!empty($boardData['error']['captcha'])) {
                        $origRow = is_array($boardData['row'] ?? null) ? $boardData['row'] : [];
                        unset($origRow['doublePostCheck']);
                        $wrongCaptcha = true;
                        $wordCaptcha = (string)$boardData['word'];
                    }

                    if (!empty($boardData['error']['spam'])) {
                        $spamWord = (string)$boardData['word'];
                        $origRow = is_array($boardData['row'] ?? null) ? $boardData['row'] : [];
                    }
                }

                if ($spamWord !== '') {
                    $out = sprintf(
                        $languageObj->getLabel('spam_detected'),
                        $spamWord
                    );
                    $lConf['dataArray.']['1.'] = [
                        'label' => 'ERROR !',
                        'type' => 'label',
                        'value' => $out,
                    ];
                }

                $lConf['dataArray.']['9995.'] = [
                    'type' => '*data[' . $table . '][NEW][prefixid]=hidden',
                    'value' => $composite->getPrefixId(),
                ];
                $lConf['dataArray.']['9996.'] = [
                    'type' => '*data[' . $table . '][NEW][reference]=hidden',
                    'value' => $ref,
                ];
                $lConf['dataArray.']['9998.'] = [
                    'type' => '*data[' . $table . '][NEW][pid]=hidden',
                    'value' => $pid,
                ];
                $lConf['dataArray.']['9999.'] = [
                    'type' => '*data[' . $table . '][NEW][parent]=hidden',
                    'value' => $parent,
                ];

                $captchaType = (string)($conf['captcha'] ?? '');
                if (
                    $captchaType !== '' &&
                    is_object($captcha = CaptchaManager::getCaptcha($extensionKey, $captchaType))
                ) {
                    $captchaMarker = [];
                    $textLabelWrap = '';
                    $markerFilled = $captcha->addGlobalMarkers(
                        $captchaMarker,
                        $request,
                        true
                    );
                    $textLabel = $languageObj->getLabel('captcha');

                    if ($wrongCaptcha) {
                        $textLabelWrap = '<strong>' .
                            sprintf(
                                $languageObj->getLabel('wrong_captcha'),
                                $wordCaptcha
                            ) .
                            '</strong><br' . $xhtmlFix . '>';
                    }

                    if ($markerFilled) {
                        $additionalText = '';
                        if ($captchaType === 'freecap') {
                            $additionalText .=
                                ($captchaMarker['###CAPTCHA_CANT_READ###'] ?? '') . '<br' . $xhtmlFix . '>' .
                                ($captchaMarker['###CAPTCHA_ACCESSIBLE###'] ?? '');
                        }
                        $lConf['dataArray.']['55.'] = [
                            'label' => $textLabel,
                            'label.' => [
                                'wrap' =>
                                    '<span class="' . $cssPrefix . 'captcha">|' .
                                    $textLabelWrap .
                                    ($captchaMarker['###CAPTCHA_IMAGE###'] ?? '') . '<br' . $xhtmlFix . '>' .
                                    ($captchaMarker['###CAPTCHA_NOTICE###'] ?? '') . '<br' . $xhtmlFix . '>' .
                                    $additionalText . '</span>',
                            ],
                            'type' => '*data[' . $table . '][NEW][' . Field::CAPTCHA . ']=input,20',
                        ];
                    } elseif ($wordCaptcha !== '') {
                        $content .= '<br' . $xhtmlFix . '>' . $textLabelWrap;
                    }
                } elseif (
                    isset($lConf['dataArray.']['55.']) &&
                    ($lConf['dataArray.']['55.']['label'] ?? '') === ''
                ) {
                    unset($lConf['dataArray.']['55.']);
                }

                                $pagePrivacy = (int)($conf['PIDprivacyPolicy'] ?? 0);
                if (!$feuserLoggedIn && $pagePrivacy > 0) {
                    $labelMap = [
                        'title' => 'privacy_policy.title',
                        'acknowledgement' => 'privacy_policy.acknowledgement',
                        'approval_required' => 'privacy_policy.approval_required',
                        'acknowledged' => 'privacy_policy.acknowledged',
                        'acknowledged_2' => 'privacy_policy.acknowledged_2',
                        'hint' => 'privacy_policy.hint',
                        'hint_1' => 'privacy_policy.hint_1',
                    ];
                    $labels = [];
                    foreach ($labelMap as $key => $languageKey) {
                        $labels[$key] = $languageObj->getLabel($languageKey);
                    }
                    $piVars = [];

                    $privacyUrl = FrontendUtility::getTypoLink_URL(
                        $cObj,
                        $pagePrivacy,
                        $piVars,
                        '',
                        []
                    );
                    $privacyUrl = str_replace(['[', ']'], ['%5B', '%5D'], $privacyUrl);

                    $textLabelWrap =
                        '<a href="' . htmlspecialchars($privacyUrl) . '">' .
                        $labels['title'] . '</a><br' . $xhtmlFix . '>' . "\r";

                    $lConf['dataArray.']['60.'] = [
                        'label' => $labels['title'] . ':',
                        'label.' => [
                            'wrap' =>
                                '<div class="' . $cssPrefix . 'privacy_policy"><strong>|</strong><br' . $xhtmlFix . '>' .
                                $textLabelWrap .
                                $labels['acknowledged_2'] . '<br' . $xhtmlFix . '>' .
                                '<strong>' . $labels['hint'] . '</strong><br' . $xhtmlFix . '>' .
                                $labels['hint_1'] . '</div>',
                        ],
                        'type' => 'label',
                        'value' => $labels['approval_required'],
                    ];

                    if (empty($request->getAttribute('privacy_policy'))) {
                        if (!isset($lConf['params.']['submit'])) {
                            $lConf['params.']['submit'] = '';
                        }
                        $lConf['params.']['submit'] .= ($useXhtml ? ' disabled="disabled" ' : ' disabled ');
                    }

                    $lConf['dataArray.']['61.']['label'] = $labels['acknowledgement'];
                    $lConf['dataArray.']['61.']['label.'] = [
                        'wrap' =>
                            '<span class="' . $cssPrefix . 'privacy_policy_checkbox">' .
                            $labels['acknowledged'] .
                            '</span>',
                    ];

                    $privacyJavaScript = $this->getPrivacyJavaScript(
                        $idPrefix . 'privacypolicy',
                        $idPrefix . 'formtypedb'
                    );

                    GeneralUtility::makeInstance(AssetCollector::class)
                        ->addInlineJavaScript(
                            $extensionKey . '-privacy_policy',
                            $privacyJavaScript
                        );
                } else {
                    if (
                        isset($lConf['dataArray.']['60.']) &&
                        ($lConf['dataArray.']['60.']['label'] ?? '') === ''
                    ) {
                        unset($lConf['dataArray.']['60.']);
                    }
                    if (
                        isset($lConf['dataArray.']['61.']) &&
                        ($lConf['dataArray.']['61.']['label'] ?? '') === ''
                    ) {
                        unset($lConf['dataArray.']['61.']);
                    }
                }

                if ($feuserLoggedIn && is_array($lConf['dataArray.'] ?? null)) {
                    foreach ($lConf['dataArray.'] as $k => $dataRow) {
                        $fieldType = (string)($dataRow['type'] ?? '');
                        if (str_contains($fieldType, '[author]')) {
                            $lConf['dataArray.'][$k]['value'] = $feUserRecord['name'] ?? '';
                        } elseif (str_contains($fieldType, '[email]')) {
                            $lConf['dataArray.'][$k]['value'] = $feUserRecord['email'] ?? '';
                        }
                    }
                }

                foreach ($setupArray as $k => $theField) {
                    $type = ($k === '300') ? 'value' : 'label';

                    if (
                        isset($lConf['dataArray.'][$k . '.']) &&
                        is_array($lConf['dataArray.'][$k . '.'])
                    ) {
                        if (
                            empty($lConf['dataArray.'][$k . '.'][$type]) ||
                            (
                                isset($lConf['dataArray.'][$k . '.'][$type . '.']) &&
                                !is_array($lConf['dataArray.'][$k . '.'][$type . '.']) ||
                                isset($lConf['dataArray.'][$k . '.'][$type . '.']['lang.']) &&
                                !is_array($lConf['dataArray.'][$k . '.'][$type . '.']['lang.']) ||
                                isset($lConf['dataArray.'][$k . '.'][$type . '.']['lang.'][$langKey . '.']) &&
                                !is_array($lConf['dataArray.'][$k . '.'][$type . '.']['lang.'][$langKey . '.'])
                            )
                        ) {
                            $lConf['dataArray.'][$k . '.'][$type] = $languageObj->getLabel($theField);

                            if ($type === 'label') {
                                if (isset($origRow[$theField])) {
                                    $lConf['dataArray.'][$k . '.']['value'] = $origRow[$theField];
                                } elseif (
                                    $theField === 'subject' &&
                                    !empty($conf['fillSubject']) &&
                                    !empty($row[$theField])
                                ) {
                                    $fillSubjectPrefix = $languageObj->getLabel('post.fillSubjectPrefix');
                                    $lConf['dataArray.'][$k . '.']['value'] = $fillSubjectPrefix . $row[$theField];
                                }
                            }
                        }
                    }
                }

                if ($composite->getTtBoardUid()) {
                    $linkParams[$composite->getPrefixId() . '[uid]'] = $composite->getTtBoardUid();
                }

                if (is_array($linkParams)) {
                    $url = FrontendUtility::getTypoLink_URL(
                        $cObj,
                        $pageId,
                        $linkParams,
                        '',
                        []
                    );
                    $lConf['type'] = $url;
                }

                if (is_array($lConf['dataArray.'] ?? null)) {
                    ksort($lConf['dataArray.']);
                }

                $out = $cObj->cObjGetSingle('FORM', $lConf);
                $content .= $out;
            }
        }

        // delete any formerly stored values
        $request = $request->withAttribute('boardData', []);
        $composite->setRequest($request);

        if ($notify !== []) {
            $sessionData['notify_me'] = $notify;
        }
        $session->setSessionData($sessionData);

        return $content;
    }
}
