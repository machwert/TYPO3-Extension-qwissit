<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

/**
 * The FlexForm of the content element "Qwissit quiz", written for the running version of TYPO3: from v12 numbers
 * are type "number" and items have "label"/"value"; v11 knows "input" with eval int and numbered items.
 */
final class FlexForm
{
    private const LL = 'LLL:EXT:qwissit/Resources/Private/Language/locallang_be.xlf:';

    public static function xml(int $major): string
    {
        $sheets = [
            'sDEF' => ['flex.sheet.content', [
                'set' => self::select($major, 'flex.set', [], \Makewert\Qwissit\Backend\ItemsProc::class . '->sets', true, '', '', true,
                    // Search field above the choice, the way to a licence below it (Backend/Form/SetSearch, SetLicence).
                    // (a field information may not hold an input field: the script moves the search above the choice).
                    '<fieldWizard><qwissitSetSearch><renderType>qwissitSetSearch</renderType></qwissitSetSearch>'
                    . '<qwissitSetLicence><renderType>qwissitSetLicence</renderType></qwissitSetLicence></fieldWizard>'),
                'scope' => self::select($major, 'flex.scope', [['flex.scope.course', 'course'], ['flex.scope.set', 'set'], ['flex.scope.exam', 'exam']], '', true, 'course'),
                'course' => self::select($major, 'flex.course', [], \Makewert\Qwissit\Backend\ItemsProc::class . '->courses', false, '', 'FIELD:scope:=:course'),
                'setExam' => self::check('flex.setExam', true, 'FIELD:scope:=:set'),
            ]],
            'sTabs' => ['flex.sheet.tabs', [
                // A new element starts without the learning page (the editor switches it on).
                'learn' => self::check('flex.learn', false),
                'practise' => self::check('flex.practise', true),
                'exam' => self::check('flex.exam', true),
                'tabOrder' => self::select($major, 'flex.tabOrder', [
                    // Short values: FormEngine splits a value of a select at commas.
                    ['flex.tabOrder.lpe', 'lpe'],
                    ['flex.tabOrder.ple', 'ple'],
                    ['flex.tabOrder.pel', 'pel'],
                    ['flex.tabOrder.elp', 'elp'],
                ], '', false, 'lpe'),
                'firstTab' => self::select($major, 'flex.firstTab', [['flex.firstTab.auto', ''], ['flex.learn', 'learn'], ['flex.practise', 'practise'], ['flex.exam', 'exam']], '', false, ''),
                'questions' => self::select($major, 'flex.questions', [['6', '6'], ['12', '12'], ['20', '20']], '', false, '20', '', false),
                'examQuestions' => self::select($major, 'flex.examQuestions', [['12', '12'], ['20', '20'], ['30', '30']], '', false, '30', '', false),
                'timeLimit' => self::number($major, 'flex.timeLimit', 0, 0, 600),
                'pass' => self::number($major, 'flex.pass', 80, 0, 100),
                'examReview' => self::select($major, 'flex.examReview', [['flex.examReview.all', 'all'], ['flex.examReview.right', 'right'], ['flex.examReview.none', 'none']], '', false, 'all'),
            ]],
            'sDisplay' => ['flex.sheet.display', [
                // Empty = the setting of the site (module Qwissit › Settings › Display).
                'display' => self::select($major, 'flex.display', [['flex.display.site', ''], ['flex.display.standard', 'standard'], ['flex.display.buttons', 'buttons']], '', true, ''),
                // "Buttons" always plays in the window: the choice only for the other displays.
                'window' => self::select($major, 'flex.window', [['flex.window.site', ''], ['flex.window.yes', '1'], ['flex.window.no', '0']], '', false, '', 'FIELD:display:!=:buttons'),
            ]],
            'sAccess' => ['flex.sheet.access', [
                'guests' => self::check('flex.guests', false),
                'loginPage' => self::page('flex.loginPage'),
            ]],
        ];
        $xml = '<T3DataStructure><sheets>';
        foreach ($sheets as $name => [$title, $fields]) {
            $xml .= '<' . $name . '><ROOT><sheetTitle>' . self::LL . $title . '</sheetTitle><type>array</type><el>';
            foreach ($fields as $field => $config) {
                $xml .= '<' . $field . '>' . $config . '</' . $field . '>';
            }
            $xml .= '</el></ROOT></' . $name . '>';
        }
        return $xml . '</sheets></T3DataStructure>';
    }

    /**
     * The default values of all fields as the DataHandler takes a FlexForm: data → sheet → lDEF → field → vDEF.
     * A new element made by the module (Put on a new page) starts with them, as one made in the form would.
     */
    public static function defaults(int $major): array
    {
        $out = ['data' => []];
        $xml = simplexml_load_string(self::xml($major));
        if ($xml === false) {
            return $out;
        }
        foreach ($xml->sheets->children() as $sheet) {
            $fields = [];
            foreach ($sheet->ROOT->el->children() as $field) {
                // XPath instead of ->config: the extension scanner takes that property for the removed TSFE
                $default = $field->xpath('config/default');
                $fields[$field->getName()] = ['vDEF' => is_array($default) && $default !== [] ? (string)$default[0] : ''];
            }
            $out['data'][$sheet->getName()] = ['lDEF' => $fields];
        }
        return $out;
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES);
    }

    private static function label(string $key, bool $translate = true): string
    {
        return $translate ? self::LL . $key : $key;
    }

    private static function field(string $label, string $config, string $condition = ''): string
    {
        return '<label>' . self::label($label) . '</label>' . ($condition !== '' ? '<displayCond>' . self::e($condition) . '</displayCond>' : '') . '<config>' . $config . '</config>';
    }

    private static function select(int $major, string $label, array $items, string $proc, bool $reload, string $default = '', string $condition = '', bool $translate = true, string $extra = ''): string
    {
        $config = '<type>select</type><renderType>selectSingle</renderType><items type="array">';
        foreach ($items as $i => [$itemLabel, $value]) {
            $text = $translate ? self::label($itemLabel) : $itemLabel;
            $config .= $major >= 12
                ? '<numIndex index="' . $i . '"><label>' . self::e($text) . '</label><value>' . self::e($value) . '</value></numIndex>'
                : '<numIndex index="' . $i . '" type="array"><numIndex index="0">' . self::e($text) . '</numIndex><numIndex index="1">' . self::e($value) . '</numIndex></numIndex>';
        }
        $config .= '</items>';
        if ($proc !== '') {
            $config .= '<itemsProcFunc>' . self::e($proc) . '</itemsProcFunc>';
        }
        if ($default !== '') {
            $config .= '<default>' . self::e($default) . '</default>';
        }
        $out = self::field($label, $config . $extra, $condition);
        return $reload ? '<onChange>reload</onChange>' . $out : $out;
    }

    private static function check(string $label, bool $default, string $condition = ''): string
    {
        return self::field($label, '<type>check</type><default>' . ($default ? '1' : '0') . '</default>', $condition);
    }

    private static function number(int $major, string $label, int $default, int $min, int $max): string
    {
        $config = $major >= 12
            ? '<type>number</type><size>5</size><range><lower>' . $min . '</lower><upper>' . $max . '</upper></range>'
            : '<type>input</type><size>5</size><eval>int</eval><range><lower>' . $min . '</lower><upper>' . $max . '</upper></range>';
        return self::field($label, $config . '<default>' . $default . '</default>');
    }

    private static function page(string $label): string
    {
        return self::field($label, '<type>group</type>' . '<allowed>pages</allowed><size>1</size><maxitems>1</maxitems><minitems>0</minitems>');
    }
}
