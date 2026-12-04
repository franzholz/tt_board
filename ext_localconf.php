<?php
declare(strict_types=1);

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

defined('TYPO3') || die('Access denied.');

(static function (string $extensionKey): void {
    $extensionConfiguration = GeneralUtility::makeInstance(ExtensionConfiguration::class)
        ->get($extensionKey);

    $existingConfig = is_array($GLOBALS['TYPO3_CONF_VARS']['EXTCONF'][$extensionKey] ?? null)
        ? $GLOBALS['TYPO3_CONF_VARS']['EXTCONF'][$extensionKey]
        : [];

    $GLOBALS['TYPO3_CONF_VARS']['EXTCONF'][$extensionKey] = is_array($extensionConfiguration)
        ? array_merge($extensionConfiguration, $existingConfig)
        : $existingConfig;
})('tt_board');
