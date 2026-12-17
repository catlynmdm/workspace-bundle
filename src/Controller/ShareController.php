<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Vezo\CatlynWorkspaceBundle\Asset\ShareLinks;
use Vezo\CatlynWorkspaceBundle\I18n\UiTranslator;

/**
 * Serves an asset behind a public link without signing in. The file is sent as a sandboxed
 * download-or-view response, so an uploaded SVG or HTML file cannot run script on this origin.
 */
class ShareController extends AbstractController
{
    public function __construct(private ShareLinks $links, private UiTranslator $i18n)
    {
    }

    #[Route('/s/{token}', name: 'catlyn_workspace_share', requirements: ['token' => '[A-Za-z0-9_-]{43}'], methods: ['GET', 'HEAD'])]
    public function open(string $token, Request $request): Response
    {
        $asset = $this->links->open($token);
        if (!$asset) {
            return new Response($this->i18n->trans('This link is not valid or has expired.'), Response::HTTP_NOT_FOUND, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'X-Robots-Tag' => 'noindex',
            ]);
        }
        $stream = $asset->getStream();
        $response = new StreamedResponse(static function () use ($stream): void {
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        });
        $name = (string) $asset->getFilename();
        $fallback = preg_replace('/[^\x20-\x7e]|[\/\\\\%"]/', '_', $name) ?: 'file';
        $disposition = $request->query->getBoolean('download') ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE;
        $response->headers->add([
            'Content-Type' => $asset->getMimeType() ?: 'application/octet-stream',
            'Content-Disposition' => $response->headers->makeDisposition($disposition, $name, $fallback),
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, max-age=300',
        ]);
        if ($size = $asset->getFileSize()) {
            $response->headers->set('Content-Length', (string) $size);
        }

        return $response;
    }
}
