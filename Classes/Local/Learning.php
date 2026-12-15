<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Local;

use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Learning page of a course of an own set: the content elements the editors put into the course (inline, like
 * EXT:news), rendered with the TypoScript of the site (RECORDS → tt_content), so they look like the other content
 * of the page. The language comes from the overlay of the page.
 *
 * Rendering needs the TypoScript of the page, which only exists while the page is rendered (Renderer::quiz sets
 * $cObj). A course opened in a set element comes from api/course without it: there the pane only names the course,
 * and the script copies the content from a <template> the set element rendered with the page.
 */
final class Learning
{
    /** Content object of the content element being rendered; null outside the rendering of a page. */
    public static ?ContentObjectRenderer $cObj = null;

    /** A learning page that holds a Qwissit element of its own must not render itself again. */
    private static bool $busy = false;

    /** The pane of the tab "Learning page" of a course. */
    public static function render(?array $course): string
    {
        if ($course === null || empty($course['content'])) {
            return '';
        }
        if (self::$cObj === null) {
            return '<div class="qw-learn qw-learn-content" data-qw-learn-from="' . (int)$course['id'] . '"></div>';
        }
        return '<div class="qw-learn qw-learn-content">' . self::content($course['content']) . '</div>';
    }

    /** For a set element: the learning pages of its courses, to be shown when a course opens (see above). */
    public static function templates(array $courses): string
    {
        if (self::$cObj === null) {
            return '';
        }
        $html = '';
        foreach ($courses as $course) {
            if (!empty($course['learning_page']) && !empty($course['content'])) {
                $html .= '<template data-qw-learn="' . (int)$course['id'] . '">' . self::content($course['content']) . '</template>';
            }
        }
        return $html;
    }

    /** @param int[] $uids content elements in the default language */
    private static function content(array $uids): string
    {
        if (self::$busy || self::$cObj === null) {
            return '';
        }
        self::$busy = true;
        try {
            return (string)self::$cObj->cObjGetSingle('RECORDS', [
                'tables' => 'tt_content',
                'source' => implode(',', array_map('intval', $uids)),
                'dontCheckPid' => 1,
            ]);
        } finally {
            self::$busy = false;
        }
    }
}
