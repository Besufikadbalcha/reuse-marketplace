<?php

namespace App\Http\Controllers;

use App\Models\BusinessStorefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SellerStorefrontLogoController extends Controller
{
    public function show(Request $request): BinaryFileResponse
    {
        $seller = $request->user();
        $storefront = $seller?->businessStorefront;

        abort_unless($storefront instanceof BusinessStorefront, 404);
        abort_unless($storefront->isLogoServableForSeller((int) $seller->id), 404);

        $path = (string) $storefront->logo_path;
        $disk = Storage::disk('local');

        abort_unless($disk->exists($path), 404);

        $response = response()->file($disk->path($path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }
}
