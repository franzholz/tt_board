<?php
declare(strict_types=1);

namespace JambageCom\TtBoard\Controller;

/***************************************************************
*  Copyright notice
*
*  (c) 2019 Franz Holzinger <franz@ttproducts.de>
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

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use JambageCom\Div2007\Utility\ConfigUtility;
use JambageCom\TtBoard\Domain\Composite;

/**
 * Creates a forum/board in tree or list style
 *
 * @author Kasper Skårhøj <kasperYYYY@typo3.com>
 * @author Franz Holzinger <franz@ttproducts.de>
 */
class RegisterPluginController
{
    protected ?ContentObjectRenderer $cObj = null;

    protected string $prefixId = '';

    /**
     * This is the incoming array by name $this->prefixId merged between POST and GET, POST taking precedence.
     * Eg. if the class name is 'tx_myext'
     * then the content of this array will be whatever comes into &tx_myext[...]=...
     */
    public array $piVars = [
        'pointer' => '',
        'mode' => '',
        'sword' => '',
        'sort' => '',
    ];

    /**
     * Should normally be set in the main function with the TypoScript content passed to the method.
     *
     * $conf['LOCAL_LANG'][_key_] is reserved for Local Language overrides.
     * $conf['CODE.']['10.']['userFunc'] reserved for setting up the USER / USER_INT object. See TSref where CODE is the code of the plugin
     */
    public array $conf = [];
    public string $extensionKey = 'tt_board';

    /**
     * This setter is called when the plugin is called from UserContentObject (USER)
     * via ContentObjectRenderer->callUserFunction().
     */
    public function setContentObjectRenderer(ContentObjectRenderer $cObj): void
    {
        $this->cObj = $cObj;
    }

    /**
     * Returns the global arrays $_GET and $_POST merged with $_POST taking precedence.
     *
     * @param string $parameter Key (variable name) from GET or POST vars
     * @return array Returns the GET vars merged recursively onto the POST vars.
     */
    private static function getRequestPostOverGetParameterWithPrefix(
        string $parameter,
        ServerRequestInterface $request,
    ): array {
        $postParameter = $request->getParsedBody()[$parameter] ?? [];
        $postParameter = is_array($postParameter) ? $postParameter : [];
        $getParameter = $request->getQueryParams()[$parameter] ?? [];
        $getParameter = is_array($getParameter) ? $getParameter : [];
        $mergedParameters = $getParameter;
        ArrayUtility::mergeRecursiveWithOverrule($mergedParameters, $postParameter);
        return $mergedParameters;
    }

    protected function initializePiVars(ServerRequestInterface $request): void
    {
        if ($this->prefixId !== '') {
            $this->piVars = self::getRequestPostOverGetParameterWithPrefix(
                $this->prefixId,
                $request
            );
        }
    }

    /**
     * Main board function. Call this from TypoScript
     */
    #[AsAllowedCallable]
    public function main(
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        $this->conf = $conf;
        $this->initializePiVars($request);

        $codeArray = $this->getCodeArray($conf, $request);
        $allowCaching = !empty($conf['allowCaching']) ? 1 : 0;

        foreach ($codeArray as $theCode) {
            $theCode = strtoupper(trim((string)$theCode));

            if (
                !isset($conf['userFunc.']) ||
                !is_array($conf['userFunc.']) ||
                !isset($conf['userFunc.'][$theCode])
            ) {
                continue;
            }

            $setupCode = (string)$conf['userFunc.'][$theCode];
            $setup = is_array($conf['userFunc.'][$theCode . '.'] ?? null)
                ? $conf['userFunc.'][$theCode . '.']
                : [];
            $newConf = $conf;

            if (isset($setup['10.']) && is_array($setup['10.'])) {
                ArrayUtility::mergeRecursiveWithOverrule(
                    $newConf,
                    $setup['10.']
                );
            }
            unset($newConf['userFunc.']);

            $contentObjectType = (string)($setup['10'] ?? '');
            if (
                !$allowCaching &&
                $contentObjectType !== '' &&
                !str_contains($contentObjectType, '_INT')
            ) {
                $contentObjectType .= '_INT';
            }

            $newSetup = [
                '10' => $contentObjectType,
                '10.' => $newConf,
            ];

            if ($this->cObj !== null) {
                $subContent = $this->cObj->cObjGetSingle(
                    $setupCode,
                    $newSetup
                );
                $content .= $subContent;
            }
        }

        return $content;
    }

    public function init(
        string &$content,
        array $conf,
        ServerRequestInterface $request,
    ): ?Composite {
        $this->conf = $conf;
        $this->initializePiVars($request);

        if ($this->cObj === null) {
            return null;
        }

        $initialization = GeneralUtility::makeInstance(
            InitializationController::class
        );
        $composite = null;
        $success = $initialization->init(
            $composite,
            $content,
            $request,
            $this->cObj,
            $conf,
            $this->extensionKey,
            $this->piVars['uid'] ?? '',
            $this->prefixId
        );

        return $success ? $composite : null;
    }

    public function processCode(
        string $theCode,
        string &$content,
        Composite $composite,
        ServerRequestInterface $request,
    ): void {
        if ($this->cObj === null) {
            return;
        }

        $action = GeneralUtility::makeInstance(
            ActionController::class
        );
        $action->processCode(
            $this->cObj,
            $theCode,
            $content,
            $composite,
            $request
        );
    }

    public function getCodeArray(array $conf, ServerRequestInterface $request): array
    {
        $flexFormSettings = [];
        $piFlexForm = $this->cObj?->data['pi_flexform'] ?? '';

        if (is_string($piFlexForm) && $piFlexForm !== '') {
            $flexFormTools = GeneralUtility::makeInstance(FlexFormTools::class);
            $flexFormSettings = $flexFormTools->convertFlexFormContentToArray($piFlexForm);
        }

        $code = ConfigUtility::getCodeFromFFvalue(
            $request,
            $flexFormSettings,
            $conf['code'] ?? '',
            is_array($conf['code.'] ?? null) ? $conf['code.'] : [],
            $conf['defaultCode'] ?? ''
        );

        $codeArray = GeneralUtility::trimExplode(
            ',',
            (string)$code,
            true
        );

        if ($codeArray === []) {
            $codeArray = [''];
        }

        return $codeArray;
    }

    protected function executeAction(
        string $theCode,
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        $composite = $this->init($content, $conf, $request);
        if ($composite === null) {
            return $content;
        }
        $this->processCode($theCode, $content, $composite, $request);
        return $content;
    }

    #[AsAllowedCallable]
    public function help(
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        return $this->executeAction('HELP', $content, $conf, $request);
    }

    #[AsAllowedCallable]
    public function listCategories(
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        return $this->executeAction('LIST_CATEGORIES', $content, $conf, $request);
    }

    #[AsAllowedCallable]
    public function listForums(
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        return $this->executeAction('LIST_FORUMS', $content, $conf, $request);
    }

    #[AsAllowedCallable]
    public function forum(
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        return $this->executeAction('FORUM', $content, $conf, $request);
    }

    #[AsAllowedCallable]
    public function postForm(
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        return $this->executeAction('POSTFORM', $content, $conf, $request);
    }

    #[AsAllowedCallable]
    public function postFormReply(
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        return $this->executeAction('POSTFORM_REPLY', $content, $conf, $request);
    }

    #[AsAllowedCallable]
    public function thread(
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        return $this->executeAction('POSTFORM_THREAD', $content, $conf, $request);
    }

    #[AsAllowedCallable]
    public function threadTree(
        string $content,
        array $conf,
        ServerRequestInterface $request,
    ): string {
        return $this->executeAction('THREAD_TREE', $content, $conf, $request);
    }
}
