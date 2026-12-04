<?php
declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die('Access denied.');

(static function (string $extensionKey): void {
    $pluginArray = ['tree', 'list'];
    $extensionName = str_replace(' ', '', ucwords(str_replace('_', ' ', $extensionKey)));

    foreach ($pluginArray as $pluginType) {
        $pluginSignature = strtolower($extensionName . '_' . $pluginType);

        ExtensionManagementUtility::addPlugin(
            [
                'label' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_tca.xlf:pi_' . $pluginType,
                'value' => $pluginSignature,
                'icon' => 'tt-board-' . $pluginType,
                'group' => 'plugins',
                'description' => 'LLL:EXT:' . $extensionKey . '/Resources/Private/Language/locallang_tca.xlf:pi_' . $pluginType . '_description',
            ],
            'CType',
            $extensionKey,
        );

        // Activate the display of the FlexForm field
        ExtensionManagementUtility::addToAllTCAtypes(
            'tt_content',
            '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:extended,pi_flexform,',
            $pluginSignature,
            'after:subheader',
        );

        // TYPO3 v14: CType signature is passed as the first argument
        ExtensionManagementUtility::addPiFlexFormValue(
            '*',
            'FILE:EXT:' . $extensionKey . '/Configuration/FlexForms/flexform_ds_pi_' . $pluginType . '.xml',
            $pluginSignature,
        );
    }
})('tt_board');
