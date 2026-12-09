<?php

namespace App\Http\Controllers;

use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** School files are never in the public folder; they are streamed per school. */
class SchoolAssetController extends Controller
{
    public function logo(CurrentSchool $current): Response
    {
        $path = $current->get()->logo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'public, max-age=86400']);
    }
}
