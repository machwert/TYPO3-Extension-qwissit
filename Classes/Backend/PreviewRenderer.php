<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend;

use TYPO3\CMS\Backend\Preview\StandardContentPreviewRenderer;
use TYPO3\CMS\Backend\View\BackendLayout\Grid\GridColumnItem;

/** Preview in the page module from TYPO3 12 on. */
final class PreviewRenderer extends StandardContentPreviewRenderer
{
    public function renderPageModulePreviewContent(GridColumnItem $item): string
    {
        // v14: getRecord() gives a Record object, the plain row comes from getRow(); v12/v13: getRecord() is the row.
        return Preview::html(method_exists($item, 'getRow') ? $item->getRow() : $item->getRecord());
    }
}
