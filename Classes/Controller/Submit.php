<?php
declare(strict_types=1);

namespace JambageCom\TtBoard\Controller;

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

use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Controller\ErrorPageController;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\DataHandling\SlugHelper;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

use JambageCom\Div2007\Captcha\CaptchaManager;
use JambageCom\Div2007\Database\QueryBuilderApi;
use JambageCom\Div2007\Utility\FrontendUtility;
use JambageCom\Div2007\Utility\MailUtility;
use JambageCom\Div2007\Utility\SystemUtility;
use JambageCom\TslibFetce\Controller\TypoScriptFrontendDataController;
use JambageCom\TtBoard\Api\Localization;
use JambageCom\TtBoard\Constants\Field;
use JambageCom\TtBoard\Domain\TtBoard;
use JambageCom\TtBoard\SessionHandler\SessionHandler;

/**
 * See TSref document: boardLib.inc / FEDATA section for details on how to use this script.
 * The static template 'plugin.tt_board' provides a working example of configuration.
 *
 * @author Kasper Skårhøj <kasperYYYY@typo3.com>
 * @author Franz Holzinger <franz@ttproducts.de>
 */
class Submit implements SingletonInterface
{
    #[AsAllowedCallable]
    public static function execute(TypoScriptFrontendDataController $pObj, array $conf): bool
    {
        $session = GeneralUtility::makeInstance(SessionHandler::class);
        $sessionData = $session->getSessionData();
        $request = $pObj->getRequest();
        $pageInformation = $request->getAttribute('frontend.page.information');
        $pageId = (int)($pageInformation?->getId() ?? $request->getAttribute('routing')?->getPageId() ?? 0);
        $boardData = is_array($request->getAttribute('boardData')) ? $request->getAttribute('boardData') : [];

        $modelObj = GeneralUtility::makeInstance(TtBoard::class);
        $modelObj->init();

        $feUser = $request->getAttribute('frontend.user');
        $feUserRecord = is_array($feUser?->user ?? null) ? $feUser->user : null;
        $allowed = $modelObj->isAllowed($conf['memberOfGroups'] ?? '', $feUserRecord);

        $result = true;
        $pid = 0;
        $prefixId = '';
        $email = '';
        $extensionKey = 'tt_board';
        $table = 'tt_board';
        $languageSubpath = '/Resources/Private/Language/';
        $row = $pObj->newData[$table]['NEW'] ?? null;

        $languageObj = GeneralUtility::makeInstance(Localization::class);
        $languageObj->init(
            $extensionKey,
            $conf,
            $request
        );
        $languageObj->loadLocalLang(
            'EXT:' . $extensionKey . $languageSubpath . 'locallang.xlf',
            false
        );

        $local_cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);

        if (is_array($row)) {
            // store the last entered row in order to allow a special output in the frontend
            $boardData['row'] = $row;

            if (isset($row['prefixid'])) {
                $prefixId = (string)$row['prefixid'];
                unset($row['prefixid']);
            }
            $pid = (int)($row['pid'] ?? $pageId);
            $local_cObj->setCurrentVal($pid);
            $email = (string)($row['email'] ?? '');
        }

        if (
            $allowed &&
            (
                empty($conf['emailCheck']) ||
                MailUtility::checkMXRecord($email)
            )
        ) {
            if (is_array($row) && trim((string)($row['message'] ?? '')) !== '') {
                do {
                    $internalFieldArray = [
                        'hidden',
                        'parent',
                        'pid',
                        'reference',
                        'doublePostCheck',
                        Field::CAPTCHA,
                        Field::SLUG,
                    ];
                    $captchaError = false;

                    if (
                        isset($row[Field::CAPTCHA]) &&
                        ($captcha = CaptchaManager::getCaptcha($extensionKey, $conf['captcha'] ?? '')) !== null &&
                        is_object($captcha)
                    ) {
                        if (
                            !$captcha->evalValues(
                                $request,
                                $row[Field::CAPTCHA],
                                $conf['captcha'] ?? ''
                            )
                        ) {
                            $captchaError = true;
                        }
                    } elseif (!empty($conf['captcha'])) {
                        $captchaError = true;
                    }

                    if ($captchaError) {
                        $boardData['error']['captcha'] = true;
                        $boardData['word'] = ($row[Field::CAPTCHA] ?? '*');
                        $result = false;
                        break;
                    }

                    $spamArray = GeneralUtility::trimExplode(',', (string)($conf['spamWords'] ?? ''), true);
                    $spamFound = false;
                    $foundSpamWord = '';

                    foreach ($row as $field => $value) {
                        if (!in_array($field, $internalFieldArray, true) && is_string($value)) {
                            foreach ($spamArray as $word) {
                                if ($word !== '' && stripos($value, $word) !== false) {
                                    $spamFound = true;
                                    $foundSpamWord = $word;
                                    break;
                                }
                            }
                        }
                        if ($spamFound) {
                            break;
                        }
                    }

                    if ($spamFound) {
                        $boardData['error']['spam'] = true;
                        $boardData['word'] = $foundSpamWord;
                        $result = false;
                        break;
                    }

                    $excludeArray = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF'][$extensionKey]['exclude'] ?? [];
                    if (!GeneralUtility::inList((string)($excludeArray[$table] ?? ''), 'cr_ip')) {
                        $row['cr_ip'] = GeneralUtility::getIndpEnv('REMOTE_ADDR');
                    }

                    if (isset($row[Field::CAPTCHA])) {
                        unset($row[Field::CAPTCHA]);
                    }

                    $tcaConfig = $GLOBALS['TCA'][$table]['columns']['slug']['config'] ?? [];
                    $helper = GeneralUtility::makeInstance(
                        SlugHelper::class,
                        $table,
                        Field::SLUG,
                        $tcaConfig
                    );
                    $row[Field::SLUG] = $helper->generate($row, $pid);

                    // Plain insert of record:
                    $newId = $pObj->execNEWinsert($table, $row);

                    // Link to this thread
                    $linkParams = [];
                    $type = $request->getAttribute('routing')?->getPageType() ?? 0;

                    if ($type) {
                        $linkParams['type'] = $type;
                    }
                    if ($prefixId !== '') {
                        $linkParams[$prefixId . '[uid]'] = $newId;
                    } else {
                        $linkParams['uid'] = $newId;
                    }

                    $url = FrontendUtility::getTypoLink_URL(
                        $local_cObj,
                        $pid,
                        $linkParams,
                        '',
                        [
                            'forceAbsoluteUrl' => 1,
                        ]
                    );

                    $pObj->clear_cacheCmd($pid);
                    SystemUtility::clearPageCacheContent_pidList($pid);

                    if ($pid !== $pageId && $pageId > 0) {
                        $pObj->clear_cacheCmd($pageId);
                        SystemUtility::clearPageCacheContent_pidList($pageId);
                    }

                    // Clear specific cache:
                    if (!empty($conf['clearCacheForPids'])) {
                        $ccPids = GeneralUtility::intExplode(',', (string)$conf['clearCacheForPids'], true);
                        foreach ($ccPids as $ccPid) {
                            if ($ccPid > 0) {
                                $pObj->clear_cacheCmd($ccPid);
                            }
                        }
                        SystemUtility::clearPageCacheContent_pidList((string)$conf['clearCacheForPids']);
                    }

                    // Send post to Mailing list ...
                    if (
                        !empty($conf['sendToMailingList']) &&
                        !empty($conf['sendToMailingList.']['email'])
                    ) {
                        $mConf = $conf['sendToMailingList.'] ?? [];

                        // If there is a FE-user group defined, then send notifiers to all FE-members of this group
                        if (!empty($mConf['sendToFEgroup'])) {
                            $sendToFEgroup = (int)$mConf['sendToFEgroup'];
                            $feUserTable = 'fe_users';
                            $queryBuilder = QueryBuilderApi::getQueryBuilder($feUserTable);
                            $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));

                            $queryBuilder
                                ->select('email')
                                ->from($feUserTable)
                                ->orWhere(
                                    $queryBuilder->expr()->eq('usergroup', $queryBuilder->createNamedParameter((string)$sendToFEgroup, Connection::PARAM_STR)),
                                    $queryBuilder->expr()->like('usergroup', $queryBuilder->createNamedParameter($sendToFEgroup . ',%', Connection::PARAM_STR)),
                                    $queryBuilder->expr()->like('usergroup', $queryBuilder->createNamedParameter('%,' . $sendToFEgroup, Connection::PARAM_STR)),
                                    $queryBuilder->expr()->like('usergroup', $queryBuilder->createNamedParameter('%,' . $sendToFEgroup . ',%', Connection::PARAM_STR))
                                );

                            $statement = $queryBuilder->executeQuery();
                            $emailListArray = [];
                            while ($feRow = $statement->fetchAssociative()) {
                                if (!empty($feRow['email'])) {
                                    $emailListArray[] = $feRow['email'];
                                }
                            }
                            $maillist_recip = implode(',', $emailListArray);
                        } else {
                            $maillist_recip = (string)$mConf['email'];
                        }

                        $replyAddress = (string)($mConf['reply'] ?? '');
                        $namePrefix = (string)($mConf['namePrefix'] ?? '');
                        $author = (string)($row['author'] ?? '');

                        $maillist_header = 'From: ' . $namePrefix . $author . ' <' . $replyAddress . '>' . "\n";
                        $maillist_header .= 'Reply-To: ' . $replyAddress;

                        // Subject
                        if (!empty($row['parent'])) {
                            $queryBuilder = QueryBuilderApi::getQueryBuilder($table);
                            $queryBuilder->setRestrictions(
                                GeneralUtility::makeInstance(FrontendRestrictionContainer::class)
                            );

                            $queryBuilder
                                ->select('subject')
                                ->from($table)
                                ->where(
                                    $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter((int)$row['parent'], Connection::PARAM_INT))
                                );

                            $statement = $queryBuilder->executeQuery();
                            $parentRow = $statement->fetchAssociative();
                            $parentSubject = (string)($parentRow['subject'] ?? '');
                            $maillist_subject = 'Re: ' . $parentSubject . ' [#' . $row['parent'] . ']';
                        } else {
                            $subject = trim((string)($row['subject'] ?? ''));
                            $maillist_subject = ($subject !== '' ? $subject : (string)($mConf['altSubject'] ?? '')) . ' [#' . $newId . ']';
                        }

                        // Message
                        $maillist_msg = "\n\n" . $languageObj->getLabel('newReply.subjectPrefix') .
                            "\n" . ($row['subject'] ?? '') . "\n\n" . $languageObj->getLabel('newReply.message') . "\n" . ($row['message'] ?? '') . "\n\n" . $languageObj->getLabel('newReply.author') . "\n" . $author . "\n\n\n";

                        $maillist_msg .= $languageObj->getLabel('newReply.followThisLink') . ':' . "\n";
                        $maillist_msg .= $url;

                        // Send
                        if (!empty($conf['debug'])) {
                            debug($maillist_recip); // keep this
                            debug($maillist_subject); // keep this
                            echo nl2br($maillist_msg . "\n");
                            debug($maillist_header); // keep this
                        } else {
                            $addresses = GeneralUtility::trimExplode(',', $maillist_recip, true);
                            foreach ($addresses as $recipientEmail) {
                                MailUtility::send(
                                    $recipientEmail,
                                    $maillist_subject,
                                    $maillist_msg,
                                    '',
                                    $replyAddress,
                                    $namePrefix . $author
                                );
                            }
                        }
                    }

                    // Notify me...
                    $notify = '';
                    if (isset($sessionData['notify_me']) && is_array($sessionData['notify_me'])) {
                        $notify = implode(',', $sessionData['notify_me']);
                    }

                    if (
                        $notify !== '' &&
                        !empty($conf['notify']) &&
                        !empty($row['email'])
                    ) {
                        $labelKeys = ['p_at', 'p_content', 'p_salutation', 'p_subject', 'p_text_snippet', 'p_url_title'];
                        $markersArray = [];
                        $markersArray['###AUTHOR###'] = trim((string)($row['author'] ?? ''));
                        $markersArray['###AUTHOR_EMAIL###'] = trim((string)($row['email'] ?? ''));
                        $markersArray['###AUTHOR_CITY###'] = trim((string)($row['city'] ?? ''));
                        $markersArray['###CR_IP###'] = (string)($row['cr_ip'] ?? '');
                        $markersArray['###HOST###'] = GeneralUtility::getIndpEnv('HTTP_HOST');
                        $markersArray['###URL###'] = $url;

                        foreach ($labelKeys as $labelKey) {
                            $markersArray['###' . strtoupper($labelKey) . '###'] = $languageObj->getLabel($labelKey);
                        }

                        if (!empty($row['parent'])) {
                            $msgFile = (string)($conf['newReply.']['msg'] ?? '');
                            $markersArray['###DID_WHAT###'] = $languageObj->getLabel('newReply.didWhat');
                            $markersArray['###SUBJECT_PREFIX###'] = $languageObj->getLabel('newReply.subjectPrefix');
                        } else {
                            $msgFile = (string)($conf['newThread.']['msg'] ?? '');
                            $markersArray['###DID_WHAT###'] = $languageObj->getLabel('newThread.didWhat');
                            $markersArray['###SUBJECT_PREFIX###'] = $languageObj->getLabel('newThread.subjectPrefix');
                        }

                        $absoluteFileName = $msgFile !== '' ? GeneralUtility::getFileAbsFileName($msgFile) : '';
                        $msg = ($absoluteFileName !== '' && is_file($absoluteFileName))
                            ? (string)file_get_contents($absoluteFileName)
                            : '';

                        $markersArray['###SUBJECT###'] = strtoupper((string)($row['subject'] ?? ''));
                        $markersArray['###BODY###'] = GeneralUtility::fixed_lgd_cs((string)($row['message'] ?? ''), 1000);

                        foreach ($markersArray as $marker => $markContent) {
                            $msg = str_replace($marker, (string)$markContent, $msg);
                        }

                        $notifyFrom = (string)($conf['notify_from'] ?? '');
                        $headers = [];
                        if ($notifyFrom !== '') {
                            $headers[] = 'FROM: ' . $notifyFrom;
                        }

                        $msgParts = explode("\n", $msg, 2);
                        $currentEmail = (string)$row['email'];
                        $filteredEmails = array_filter(
                            GeneralUtility::trimExplode(',', $notify, true),
                            static fn (string $item): bool => $currentEmail === $item
                        );
                        $uniqueEmails = array_unique($filteredEmails);

                        if (!empty($conf['debug'])) {
                            debug(implode(',', $uniqueEmails)); // keep this
                            debug($headers); // keep this
                            debug($msgParts); // keep this
                        } else {
                            $senderArray = preg_split(
                                '/(<|>)/',
                                $notifyFrom,
                                3,
                                PREG_SPLIT_DELIM_CAPTURE
                            );
                            $fromEmail = (is_array($senderArray) && count($senderArray) >= 4)
                                ? trim($senderArray[2])
                                : trim($senderArray[0] ?? '');
                            $fromName = trim($senderArray[0] ?? '');

                            foreach ($uniqueEmails as $recipientEmail) {
                                if (
                                    empty($conf['emailCheck']) ||
                                    MailUtility::checkMXRecord($recipientEmail)
                                ) {
                                    MailUtility::send(
                                        $recipientEmail,
                                        $msgParts[0] ?? '',
                                        $msgParts[1] ?? '',
                                        '',
                                        $fromEmail,
                                        $fromName
                                    );
                                }
                            }
                        }
                    }
                } while (false); // Execute this loop only once.
            }
        } else {
            if ($allowed) {
                if ($email !== '') {
                    $message = sprintf($languageObj->getLabel('error_email'), $email);
                } else {
                    $message = sprintf($languageObj->getLabel('error_no_email'), $email);
                }
            } else {
                $message = $languageObj->getLabel('error_no_permission');
            }

            $title = $languageObj->getLabel('error_access_denied');
            GeneralUtility::makeInstance(ErrorPageController::class)->errorAction(
                $title,
                $message
            );
            $session->setSessionData([
                'error-title' => $title,
                'error-message' => $message,
            ]);
        }

        $request = $request->withAttribute('boardData', $boardData);
        $pObj->setRequest($request);

        return $result;
    }
}
