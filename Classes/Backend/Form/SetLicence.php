<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Backend\Form;

use Makewert\Qwissit\Api\ApiError;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Backend\ItemsProc;
use Makewert\Qwissit\Backend\Links;
use Makewert\Qwissit\Frontend\Block;
use Makewert\Qwissit\Service\T;
use TYPO3\CMS\Backend\Form\AbstractNode;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Field wizard below the choice of the set: for a Qwissit set that runs as a trial or needs a licence, what that
 * means and the button "Get a licence" (administrators only, like the purchase in the module). The button opens the
 * module in a new tab, so the form stays as it is.
 */
final class SetLicence extends AbstractNode
{
    public function render(): array
    {
        $result = $this->initializeResultArray();
        $user = $GLOBALS['BE_USER'] ?? null;
        $value = $this->data['parameterArray']['itemFormElValue'] ?? '';
        $value = (string)(is_array($value) ? reset($value) : $value);
        if (!is_object($user) || !$user->isAdmin() || !str_starts_with($value, 'q:')) {
            return $result;
        }
        $pid = (int)($this->data['effectivePid'] ?? $this->data['databaseRow']['pid'] ?? 0);
        $client = ItemsProc::clientFor($pid);
        if ($client === null || !$client->isConnected()) {
            return $result;
        }
        self::useBackendLanguage();
        try {
            $set = Client::findSet($client->catalog(T::lang()), (int)substr($value, 2));
            $site = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByPageId($pid);
        } catch (ApiError | \Throwable $e) {
            return $result;
        }
        if (!$set || !empty($set['usable'])) {
            return $result;
        }
        $e = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES);
        $text = Block::licenceText($set, !empty($set['trial']) ? 'trial' : 'licence');
        $url = Links::module(['action' => 'buy', 'site' => $site->getIdentifier(), 'set' => (int)$set['id']]);
        $result['html'] = '<div class="callout callout-info" style="max-width: 720px; margin: 8px 0 0;"><div class="callout-body">'
            . '<p style="margin: 0 0 8px;">' . $e($text) . '</p>'
            . '<a class="btn btn-primary" href="' . $e($url) . '" target="_blank" rel="noopener">' . $e(T::__('Get a licence')) . '</a></div></div>';
        return $result;
    }

    /** Texts in the language of the backend user (as ItemsProc). */
    public static function useBackendLanguage(): void
    {
        $lang = (string)($GLOBALS['BE_USER']->user['lang'] ?? $GLOBALS['BE_USER']->uc['lang'] ?? 'en');
        T::setLang($lang === '' || $lang === 'default' ? 'en' : $lang);
    }
}
