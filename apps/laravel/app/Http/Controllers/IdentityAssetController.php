<?php

namespace App\Http\Controllers;

class IdentityAssetController extends Controller
{
    public function __invoke(string $name)
    {
        abort_unless(preg_match('/^[a-f0-9]{20}\.(png|webp|svg|jpg|ico)$/', $name), 404);
        $directory = config('sahodcheck.brandmark_dir');
        abort_unless($directory && is_file($directory.'/assets/'.$name), 404);

        return response()->file($directory.'/assets/'.$name, [
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
