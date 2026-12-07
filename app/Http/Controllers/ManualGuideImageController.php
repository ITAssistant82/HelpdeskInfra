<?php

namespace App\Http\Controllers;

use App\Support\ManualGuides\ManualGuideRepository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ManualGuideImageController extends Controller
{
    public function __invoke(Request $request, ManualGuideRepository $guides, string $slug, string $filename): Response
    {
        if ($request->user() === null) {
            return redirect()->guest('/admin/login');
        }

        $path = $guides->imagePathFor($request->user(), $slug, $filename);
        abort_if($path === null, 404);

        $response = response()->file($path, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
        $response->setPrivate();

        return $response;
    }
}
