<?php

namespace App\Http\Controllers;

use App\Models\SellerVerificationDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SellerVerificationDocumentController extends Controller
{
    public function show(Request $request, SellerVerificationDocument $document): BinaryFileResponse
    {
        $seller = $request->user();

        abort_unless($seller !== null, 404);
        abort_unless($document->isServableForSeller((int) $seller->id), 404);

        $disk = Storage::disk('verification_documents');
        $path = (string) $document->private_path;

        abort_unless($disk->exists($path), 404);

        $response = response()->file($disk->path($path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }
}
