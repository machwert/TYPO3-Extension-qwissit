<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend\Form;

use Makewert\Qwissit\Compat\Typo3Version;
use Makewert\Qwissit\Service\T;
use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;

/**
 * Field wizard of the choice of the set: a search field (a field information may hold no input field; the script
 * puts it above the choice). The script (Resources/Public/JavaScript/Backend/
 * SetSearch.js) keeps the sets whose name or subject contains the text and shows them as an open list.
 */
final class SetSearch extends AbstractNode
{
    public function render(): array
    {
        $result = $this->initializeResultArray();
        SetLicence::useBackendLanguage();
        $label = T::__('Search sets');
        $result['html'] = '<div class="form-control-wrap" style="max-width: 380px; margin-bottom: 6px;">'
            . '<input type="search" class="form-control" data-qw-set-search autocomplete="off" placeholder="'
            . htmlspecialchars($label . ' …', ENT_QUOTES) . '" aria-label="' . htmlspecialchars($label, ENT_QUOTES) . '"></div>';
        if (Typo3Version::atLeast(12)) {
            $result['javaScriptModules'][] = JavaScriptModuleInstruction::create('@makewert/qwissit/SetSearch.js');
        } else {
            // TYPO3 11: RequireJS loads the same file (it has no define(), which RequireJS accepts). As an
            // instruction: a plain module name in this list is deprecated in TYPO3 11.5.
            // @extensionScannerIgnoreLine v11 only
            $result['requireJsModules'][] = JavaScriptModuleInstruction::forRequireJS('TYPO3/CMS/Qwissit/Backend/SetSearch');
        }
        return $result;
    }
}
