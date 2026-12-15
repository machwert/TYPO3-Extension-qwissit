<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Compat;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A page of the backend module with HTML made by the extension: v11 sets it into the ModuleTemplate, from v12 a
 * tiny Fluid template (Resources/Private/Templates/Module.html) prints it inside the layout "Module" of the core.
 */
final class BackendPage
{
    public static function response(ServerRequestInterface $request, string $title, string $html): ResponseInterface
    {
        $template = GeneralUtility::makeInstance(ModuleTemplateFactory::class)->create($request);
        $template->setTitle($title);
        $renderer = GeneralUtility::makeInstance(PageRenderer::class);
        $renderer->addCssFile('EXT:qwissit/Resources/Public/Css/backend.css');
        // a plain file (no module system): the same in v11 (RequireJS) and v12+ (import maps), allowed by the backend CSP
        $renderer->addJsFile('EXT:qwissit/Resources/Public/JavaScript/backend.js');
        if (Typo3Version::atLeast(12)) {
            $template->assign('content', $html);
            return $template->renderResponse('Module');
        }
        // v11 only (guarded above).
        $template->setContent($html);
        // @extensionScannerIgnoreLine
        return new HtmlResponse($template->renderContent());
    }
}
