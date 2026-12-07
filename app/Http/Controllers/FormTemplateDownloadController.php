<?php

namespace App\Http\Controllers;

use App\Models\Guide;
use App\Support\FormTemplates\FormTemplateFiles;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FormTemplateDownloadController extends Controller
{
    public function __invoke(Request $request, FormTemplateFiles $files, Guide $guide, string $index): Response
    {
        if ($request->user() === null) {
            return redirect()->guest('/admin/login');
        }

        $number = filter_var($index, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 999999]]);
        abort_if($number === false, 404);

        $file = $files->fileFor($request->user(), $guide, $number);
        abort_if($file === null, 404);

        $response = response()->download($file['absolute_path'], $file['filename'], [
            'Content-Type' => $file['mime_type'],
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
        $response->setPrivate();

        return $response;
    }
}
