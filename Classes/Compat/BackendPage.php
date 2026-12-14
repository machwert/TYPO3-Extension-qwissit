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
        GeneralUtility::makeInstance(PageRenderer::class)->addCssFile('EXT:qwissit/Resources/Public/Css/backend.css');
        if (Typo3Version::atLeast(12)) {
            $template->assign('content', $html);
            return $template->renderResponse('Module');
        }
        $template->setContent($html);
        return new HtmlResponse($template->renderContent());
    }
}
