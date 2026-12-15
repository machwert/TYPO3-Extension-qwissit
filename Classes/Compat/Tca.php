<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Compat;

/**
 * Pieces of the TCA of the own sets that differ between TYPO3 11 and 12–14, so the TCA files stay the same in every
 * version and no migration of the TCA writes deprecations: items as list or with label/value, "required", numbers,
 * colours and the picture (FAL).
 */
final class Tca
{
    public const LL = 'LLL:EXT:qwissit/Resources/Private/Language/locallang_be.xlf:';

    /** An item of a select field. */
    public static function item(string $label, string $value): array
    {
        return Typo3Version::atLeast(12) ? ['label' => $label, 'value' => $value] : [$label, $value];
    }

    /** A text field of one line. */
    public static function input(int $max, bool $required = false, string $eval = 'trim'): array
    {
        $config = ['type' => 'input', 'size' => 40, 'max' => $max, 'eval' => $eval];
        return self::required($config, $required);
    }

    /** A text field of several lines (rich text with $rte). */
    public static function text(bool $required = false, bool $rte = false): array
    {
        $config = ['type' => 'text', 'cols' => 60, 'rows' => $rte ? 6 : 3, 'eval' => 'trim'];
        if ($rte) {
            $config['enableRichtext'] = true;
        }
        return self::required($config, $required);
    }

    private static function required(array $config, bool $required): array
    {
        if (!$required) {
            return $config;
        }
        if (Typo3Version::atLeast(12)) {
            $config['required'] = true;
        } else {
            $config['eval'] = trim(($config['eval'] ?? '') . ',required', ',');
        }
        return $config;
    }

    public static function color(string $default): array
    {
        if (Typo3Version::atLeast(12)) {
            return ['type' => 'color', 'size' => 10, 'default' => $default, 'required' => true];
        }
        return ['type' => 'input', 'renderType' => 'colorpicker', 'size' => 10, 'default' => $default, 'eval' => 'trim,required'];
    }

    public static function check(bool $default): array
    {
        return ['type' => 'check', 'renderType' => 'checkboxToggle', 'default' => $default ? 1 : 0];
    }

    /** The picture of a question: one file of the file list (images only). */
    public static function image(): array
    {
        if (Typo3Version::atLeast(12)) {
            return ['type' => 'file', 'maxitems' => 1, 'allowed' => 'common-image-types'];
        }
        // TYPO3 11 only (guarded above): the helper is gone from 13 on.
        // @extensionScannerIgnoreLine
        return \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::getFileFieldTCAConfig(
            'image',
            ['maxitems' => 1],
            (string)($GLOBALS['TYPO3_CONF_VARS']['GFX']['imagefile_ext'] ?? 'gif,jpg,jpeg,png,svg,webp')
        );
    }

    /** Records of another table, edited inline, in the order of their field "sorting". */
    public static function inline(string $table, string $new, int $min = 0, int $max = 0, string $field = 'parentid'): array
    {
        $config = [
            'type' => 'inline',
            'foreign_table' => $table,
            'foreign_field' => $field,
            'foreign_sortby' => 'sorting',
            // No collapseAll: with it (true or false) TYPO3 ignores which records the editor opened, and every
            // reload of the form (e.g. after changing the type of a content element) closes them all again.
            // Without it records start closed and the opened ones stay open.
            'appearance' => [
                'useSortable' => true,
                'expandSingle' => true,
                'newRecordLinkTitle' => $new,
                'levelLinksPosition' => 'bottom',
                'showPossibleLocalizationRecords' => true,
                'showAllLocalizationLink' => true,
                'showSynchronizationLink' => true,
            ],
        ];
        if ($min > 0) {
            $config['minitems'] = $min;
        }
        if ($max > 0) {
            $config['maxitems'] = $max;
        }
        return $config;
    }

    /** ctrl of a table of the own sets. */
    public static function ctrl(string $key, string $label, bool $sorted = true): array
    {
        $ctrl = [
            'title' => self::LL . $key,
            'label' => $label,
            'tstamp' => 'tstamp',
            'crdate' => 'crdate',
            'delete' => 'deleted',
            'languageField' => 'sys_language_uid',
            'transOrigPointerField' => 'l10n_parent',
            'transOrigDiffSourceField' => 'l10n_diffsource',
            'translationSource' => 'l10n_source',
            'enablecolumns' => ['disabled' => 'hidden'],
            'typeicon_classes' => ['default' => 'qwissit-quiz'],
        ];
        if ($sorted) {
            $ctrl['sortby'] = 'sorting';
        } else {
            $ctrl['default_sortby'] = 'title';
        }
        return $ctrl;
    }

    /** Columns every table of the own sets has: language, original, diff source, hidden. */
    public static function systemColumns(string $table): array
    {
        $parent = [
            'type' => 'select',
            'renderType' => 'selectSingle',
            'items' => [self::item('', '0')],
            'foreign_table' => $table,
            'foreign_table_where' => 'AND {#' . $table . '}.{#pid}=###CURRENT_PID### AND {#' . $table . '}.{#sys_language_uid} IN (-1,0)',
            'default' => 0,
        ];
        return [
            'sys_language_uid' => [
                'exclude' => true,
                'label' => 'LLL:EXT:core/Resources/Private/Language/locallang_general.xlf:LGL.language',
                'config' => ['type' => 'language'],
            ],
            'l10n_parent' => [
                'displayCond' => 'FIELD:sys_language_uid:>:0',
                // v14.3 marks the old label reference as deprecated; v11–v13 know only that one.
                'label' => Typo3Version::atLeast(14) ? 'core.db.general:l18n_parent' : 'LLL:EXT:core/Resources/Private/Language/locallang_general.xlf:LGL.l18n_parent',
                'config' => $parent,
            ],
            'l10n_source' => ['config' => ['type' => 'passthrough']],
            'l10n_diffsource' => ['config' => ['type' => 'passthrough', 'default' => '']],
            'hidden' => [
                'exclude' => true,
                'label' => 'LLL:EXT:core/Resources/Private/Language/locallang_general.xlf:LGL.hidden',
                'config' => self::check(false),
            ],
            'parentid' => ['config' => ['type' => 'passthrough']],
        ];
    }
}
