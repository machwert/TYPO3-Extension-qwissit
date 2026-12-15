<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Service;

use Makewert\Qwissit\Compat\Typo3Version;
use TYPO3\CMS\Core\Localization\LocalizationFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Texts of the extension. The English text is the key in the XLIFF files (as in the WordPress plugin, whose
 * translations the files take over), so the code reads like the page it makes. Languages of Qwissit: de, en, es,
 * fr, hi, zh; a text without translation stays English.
 */
final class T
{
    public const FILE = 'EXT:qwissit/Resources/Private/Language/locallang.xlf';
    public const LANGUAGES = ['de', 'en', 'es', 'fr', 'hi', 'zh'];

    private static string $lang = 'en';
    /** @var array<string,array<string,string>> */
    private static array $labels = [];

    /** Language of the texts from now on. */
    public static function setLang(string $lang): void
    {
        self::$lang = self::normalize($lang);
    }

    /** Language of the backend user of this request (English without one). */
    public static function useBackendUser(): void
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        $lang = is_object($user) ? (string)($user->user['lang'] ?? $user->uc['lang'] ?? 'en') : 'en';
        self::setLang($lang === '' || $lang === 'default' ? 'en' : $lang);
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    /** Qwissit language of a locale or language code (de_DE, de-CH, fr …), English for any other. */
    public static function normalize(string $code): string
    {
        $code = strtolower(substr(trim($code), 0, 2));
        return in_array($code, self::LANGUAGES, true) ? $code : 'en';
    }

    /** The text in the current language. */
    public static function __(string $text): string
    {
        if (self::$lang === 'en') {
            return $text;
        }
        $labels = self::labels(self::$lang);
        return isset($labels[$text]) && $labels[$text] !== '' ? $labels[$text] : $text;
    }

    /** The text with sprintf values. */
    public static function f(string $text, ...$values): string
    {
        return vsprintf(self::__($text), $values);
    }

    /** Singular or plural, with the number as first value. */
    public static function n(string $single, string $plural, int $count, ...$values): string
    {
        return vsprintf(self::__($count === 1 ? $single : $plural), $values === [] ? [$count] : $values);
    }

    /** @return array<string,string> */
    private static function labels(string $lang): array
    {
        if (!isset(self::$labels[$lang])) {
            $data = GeneralUtility::makeInstance(LocalizationFactory::class)->getParsedData(self::FILE, $lang);
            // v11–v13: [lang => [key => [0 => [source, target]]]]; v14 (Symfony translator): [key => text].
            $entries = Typo3Version::atLeast(14) ? $data : (array)($data[$lang] ?? []);
            $labels = [];
            foreach ($entries as $key => $entry) {
                $target = is_string($entry) ? $entry : ($entry[0]['target'] ?? $entry['target'] ?? '');
                if (is_string($target) && $target !== '') {
                    $labels[(string)$key] = $target;
                }
            }
            self::$labels[$lang] = $labels;
        }
        return self::$labels[$lang];
    }
}
