<?php
declare(strict_types=1);

namespace JambageCom\TtBoard\Controller;

/***************************************************************
*  Copyright notice
*
*  (c) 2019 Kasper Skårhøj <kasperYYYY@typo3.com>
*  All rights reserved
*
*  This script is part of the TYPO3 project. The TYPO3 project is
*  free software; you can redistribute it and/or modify
*  it under the terms of the GNU General Public License as published by
*  the Free Software Foundation; either version 2 of the License or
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

use JambageCom\Div2007\Utility\ViewUtility;
use JambageCom\TtBoard\Domain\Composite;
use JambageCom\TtBoard\View\Form;
use JambageCom\TtBoard\View\Forum;
use JambageCom\TtBoard\View\ForumList;
use JambageCom\TtBoard\View\ForumThread;
use JambageCom\TtBoard\View\Tree;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * ActionController
 *
 * Function library for a forum / board in tree or list style
 *
 * @author Kasper Skårhøj <kasperYYYY@typo3.com>
 * @author Franz Holzinger <franz@ttproducts.de>
 */
class ActionController implements SingletonInterface
{
    /**
     * Returns a message, formatted
     */
    public static function outMessage(string $string, string $content = ''): string
    {
        return '
        <hr>
        <h3>' . $string . '</h3>
        ' . $content . '
        <hr>
        ';
    }

    public function processCode(
        ContentObjectRenderer $cObj,
        string $theCode,
        string|bool &$content,
        Composite $composite,
        ServerRequestInterface $request,
    ): bool {
        if ($composite->getRequest() === null) {
            $composite->setRequest($request);
        }

        $conf = $composite->getConf();
        $contentTmp = '';
        $newContent = '';
        $ref = (string)($conf['ref'] ?? '');
        $linkParams = is_array($conf['linkParams.'] ?? null) ? $conf['linkParams.'] : [];

        switch ($theCode) {
            case 'LIST_CATEGORIES':
            case 'LIST_FORUMS':
                $forumList = GeneralUtility::makeInstance(ForumList::class);
                $newContent = $forumList->render(
                    $theCode,
                    $composite,
                    $linkParams
                );
                break;

            case 'POSTFORM':
            case 'POSTFORM_REPLY':
            case 'POSTFORM_THREAD':
                $pidArray = GeneralUtility::trimExplode(
                    ',',
                    (string)$composite->getPidList(),
                    true
                );
                $pid = (int)($pidArray[0] ?? 0);
                $form = GeneralUtility::makeInstance(Form::class);
                $newContent = $form->render(
                    $cObj,
                    $theCode,
                    $pid,
                    $ref,
                    $linkParams,
                    $composite
                );
                break;

            case 'FORUM':
            case 'THREAD_TREE':
                $pid = (int)$composite->getPidForum();
                $treeView = null;

                if (!empty($conf['tree'])) {
                    $treeView = GeneralUtility::makeInstance(
                        Tree::class,
                        $composite->getModelObj(),
                        $conf['iconCode.'] ?? []
                    );
                }
                $uid = (int)$composite->getTtBoardUid();

                if (($uid > 0 || $ref !== '') && $theCode === 'FORUM') {
                    $view = GeneralUtility::makeInstance(ForumThread::class);
                } else {
                    $view = GeneralUtility::makeInstance(Forum::class);
                }
                $newContent = $view->render(
                    $composite,
                    $treeView,
                    $conf,
                    $ref,
                    $theCode,
                    $linkParams,
                    $pid
                );
                break;

            default:
                $contentTmp = 'error';
                break;
        }

        if ($content === false) {
            $content = static::outMessage((string)$composite->getErrorMessage());
            return true;
        }

        if ($contentTmp === 'error') {
            $fileName = 'EXT:' . $composite->getExtensionKey() . '/Resources/Private/Templates/board_help.tmpl';
            $absoluteFileName = GeneralUtility::getFileAbsFileName($fileName);
            $helpTemplate = ($absoluteFileName !== '' && is_file($absoluteFileName))
                ? (string)file_get_contents($absoluteFileName)
                : '';

            $newContent = ViewUtility::displayHelpPage(
                $composite->getLanguageObj(),
                $composite->getCObj(),
                $helpTemplate,
                $composite->getExtensionKey(),
                $composite->getErrorMessage(),
                $theCode
            );
            $composite->setErrorMessage('');
        }

        $content .= $newContent;
        return true;
    }
}
