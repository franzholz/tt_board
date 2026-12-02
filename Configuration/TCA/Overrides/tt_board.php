<?php
declare(strict_types=1);

use JambageCom\TtBoard\Utility\TcaModifier;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die('Access denied.');

(static function (string $extensionKey, string $table): void {
    ExtensionManagementUtility::addToInsertRecords($table);
    TcaModifier::removeExcludedFields($GLOBALS['TCA'][$table], $table);
})('tt_board', basename(__FILE__, '.php'));
