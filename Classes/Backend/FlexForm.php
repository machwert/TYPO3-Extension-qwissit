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
                'set' => self::select($major, 'flex.set', [], \Makewert\Qwissit\Backend\ItemsProc::class . '->sets', true),
                'scope' => self::select($major, 'flex.scope', [['flex.scope.course', 'course'], ['flex.scope.set', 'set'], ['flex.scope.exam', 'exam']], '', true, 'course'),
                'course' => self::select($major, 'flex.course', [], \Makewert\Qwissit\Backend\ItemsProc::class . '->courses', false, '', 'FIELD:scope:=:course'),
                'setExam' => self::check('flex.setExam', true, 'FIELD:scope:=:set'),
            ]],
            'sTabs' => ['flex.sheet.tabs', [
                'learn' => self::check('flex.learn', true),
                'practise' => self::check('flex.practise', true),
                'exam' => self::check('flex.exam', true),
                'firstTab' => self::select($major, 'flex.firstTab', [['flex.firstTab.auto', ''], ['flex.learn', 'learn'], ['flex.practise', 'practise'], ['flex.exam', 'exam']], '', false, ''),
                'tabOrder' => self::select($major, 'flex.tabOrder', [
                    // Short values: FormEngine splits a value of a select at commas.
                    ['flex.tabOrder.lpe', 'lpe'],
                    ['flex.tabOrder.ple', 'ple'],
                    ['flex.tabOrder.pel', 'pel'],
                    ['flex.tabOrder.elp', 'elp'],
                ], '', false, 'lpe'),
                'questions' => self::select($major, 'flex.questions', [['6', '6'], ['12', '12'], ['20', '20']], '', false, '20', '', false),
                'examQuestions' => self::select($major, 'flex.examQuestions', [['12', '12'], ['20', '20'], ['30', '30']], '', false, '30', '', false),
                'timeLimit' => self::number($major, 'flex.timeLimit', 0, 0, 600),
                'pass' => self::number($major, 'flex.pass', 80, 0, 100),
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

    private static function select(int $major, string $label, array $items, string $proc, bool $reload, string $default = '', string $condition = '', bool $translate = true): string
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
        $out = self::field($label, $config, $condition);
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
