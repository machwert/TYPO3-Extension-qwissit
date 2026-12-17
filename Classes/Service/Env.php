<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Service;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Compat\SiteBase;
use Makewert\Qwissit\Domain\Installation;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * What a frontend request of the extension works with: the site and its language, the installation of the site and
 * the person (frontend user, guest or editor with a backend session). Set once by the endpoint middleware or the
 * renderer of the content element.
 */
final class Env
{
    private static ?self $current = null;

    public ServerRequestInterface $request;
    public Site $site;
    public SiteLanguage $language;
    /** Language code for Qwissit (de, en, …). */
    public string $langCode;
    public int $languageId;
    public Client $client;

    private function __construct(ServerRequestInterface $request, Site $site, SiteLanguage $language)
    {
        $this->request = $request;
        $this->site = $site;
        $this->language = $language;
        $this->langCode = T::normalize(self::languageCode($language));
        // SiteLanguage::getLanguageId() is current API; the scanner confuses it with an old event method.
        // @extensionScannerIgnoreLine
        $this->languageId = $language->getLanguageId();
        $this->client = new Client(Installation::forSite($site->getIdentifier(), SiteBase::of($site, $request)));
        T::setLang($this->langCode);
    }

    /** Env of a request that belongs to a site, else null. */
    public static function fromRequest(ServerRequestInterface $request): ?self
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site) {
            return null;
        }
        if (!$language instanceof SiteLanguage) {
            $language = $site->getDefaultLanguage();
        }
        self::$current = new self($request, $site, $language);
        return self::$current;
    }

    public static function current(): ?self
    {
        if (self::$current === null && ($GLOBALS['TYPO3_REQUEST'] ?? null) instanceof ServerRequestInterface) {
            return self::fromRequest($GLOBALS['TYPO3_REQUEST']);
        }
        return self::$current;
    }

    /** ISO code of a site language: getLocale() from TYPO3 12 on, the two-letter code of the configuration in 11. */
    public static function languageCode(SiteLanguage $language): string
    {
        if (method_exists($language, 'getLocale') && is_object($language->getLocale()) && method_exists($language->getLocale(), 'getLanguageCode')) {
            return (string)$language->getLocale()->getLanguageCode();
        }
        // v11: getLocale() is a string; the two-letter code comes from the configuration of the language.
        $config = $language->toArray();
        $code = (string)($config['twoLetterIsoCode'] ?? $config['iso-639-1'] ?? '');
        return $code !== '' ? $code : substr((string)$language->getLocale(), 0, 2);
    }

    /** Path of the site language with slash at the end, e.g. /schule/en/. */
    public function languagePath(): string
    {
        $path = (string)$this->language->getBase()->getPath();
        return '/' . trim($path, '/') . ($path === '' || trim($path, '/') === '' ? '' : '/');
    }

    /** Endpoints of the content element's script. */
    public function restBase(): string
    {
        return $this->languagePath() . '_qwissit/api/';
    }

    /** Path of the proxy, as frames and the signed launch name it. */
    /**
     * scheme://host[:port] of the requested page: the site routing bound the host to a language of this site, so it
     * is the domain of that language ('' without a host, e.g. on the command line).
     */
    public function origin(): string
    {
        $params = $this->request->getAttribute('normalizedParams');
        return $params instanceof NormalizedParams ? SiteBase::origin($params->getRequestHost()) : '';
    }

    public function proxyBase(): string
    {
        return $this->languagePath() . '_qwissit/p/';
    }

    public function proxyUrl(string $path): string
    {
        return $this->proxyBase() . ltrim($path, '/');
    }

    public function context(): Context
    {
        return GeneralUtility::makeInstance(Context::class);
    }

    public function userId(): int
    {
        $aspect = $this->context()->getAspect('frontend.user');
        return $aspect->isLoggedIn() ? (int)$aspect->get('id') : 0;
    }

    /** @return int[] groups of the frontend user (with -2 "any login" or -1 "hide at login" as TYPO3 counts them) */
    public function groupIds(): array
    {
        return array_map('intval', (array)$this->context()->getAspect('frontend.user')->get('groupIds'));
    }

    /** The editor with a backend session who may edit the page: plays previews. */
    /** uid of the backend user of this request (0 = none). */
    public function backendUserId(): int
    {
        $beUser = $GLOBALS['BE_USER'] ?? null;
        return is_object($beUser) && is_array($beUser->user ?? null) ? (int)($beUser->user['uid'] ?? 0) : 0;
    }

    public function isEditor(int $pageUid): bool
    {
        $beUser = $GLOBALS['BE_USER'] ?? null;
        if (!is_object($beUser) || !is_array($beUser->user ?? null) || empty($beUser->user['uid'])) {
            return false;
        }
        if ($beUser->isAdmin()) {
            return true;
        }
        $page = \TYPO3\CMS\Backend\Utility\BackendUtility::getRecord('pages', $pageUid);
        return is_array($page) && $beUser->doesUserHaveAccess($page, 16);
    }

    public function isAdmin(): bool
    {
        $beUser = $GLOBALS['BE_USER'] ?? null;
        return is_object($beUser) && is_array($beUser->user ?? null) && !empty($beUser->user['uid']) && $beUser->isAdmin();
    }

    public function isHttps(): bool
    {
        return $this->request->getUri()->getScheme() === 'https';
    }

    /** Address of the visitor for the limit of new guests (REMOTE_ADDR, or what TYPO3 knows behind a reverse proxy). */
    public function clientIp(): string
    {
        $params = $this->request->getAttribute('normalizedParams');
        if ($params instanceof NormalizedParams) {
            return $params->getRemoteAddress();
        }
        return (string)($this->request->getServerParams()['REMOTE_ADDR'] ?? '');
    }
}
