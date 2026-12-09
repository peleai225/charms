<?php

namespace App\Http\Controllers\Front;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\PushKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Application installable (PWA) : manifeste, icônes et clé publique des notifications.
 */
class PwaController extends Controller
{
    private const SIZES = [96, 180, 192, 512];

    public function manifest(): JsonResponse
    {
        $siteName = Setting::get('site_name', config('app.name'));
        $icons = collect([192, 512])->flatMap(fn ($s) => [
            ['src' => url("/pwa-icon/{$s}"), 'sizes' => "{$s}x{$s}", 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => url("/pwa-icon/{$s}?maskable=1"), 'sizes' => "{$s}x{$s}", 'type' => 'image/png', 'purpose' => 'maskable'],
        ])->all();

        return response()->json([
            'id' => '/',
            'name' => $siteName,
            'short_name' => Str::limit($siteName, 12, ''),
            'description' => Setting::get('site_description', ''),
            'start_url' => '/?source=pwa',
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#ffffff',
            'theme_color' => \App\Support\ThemeColors::hex(Setting::get('primary_color'), '#2563EB'),
            'lang' => 'fr',
            'categories' => ['shopping', 'books', 'education'],
            'icons' => $icons,
            'shortcuts' => array_values(array_filter([
                Setting::get('book_mode', '0') === '1' ? ['name' => 'Listes scolaires', 'url' => '/listes-scolaires'] : null,
                ['name' => 'Mon panier', 'url' => '/panier'],
                ['name' => 'Mes commandes', 'url' => '/mon-compte/commandes'],
            ])),
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Icône carrée PNG tirée du logo (sinon du favicon, sinon l'initiale sur la couleur du thème).
     * « maskable » : marge de 20 % pour que le cercle/squircle du téléphone ne coupe pas le logo.
     */
    public function icon(int $size): Response
    {
        abort_unless(in_array($size, self::SIZES, true), 404);
        $maskable = request()->boolean('maskable');

        $png = cache()->remember("pwa_icon_{$size}_".(int) $maskable.'_'.md5((string) Setting::get('logo').Setting::get('favicon').Setting::get('primary_color')), 86400,
            fn () => base64_encode($this->render($size, $maskable)));

        return response(base64_decode($png), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    public function publicKey(): JsonResponse
    {
        return response()->json(['key' => PushKeys::publicKey()]);
    }

    private function render(int $size, bool $maskable): string
    {
        $canvas = imagecreatetruecolor($size, $size);
        [$r, $g, $b] = sscanf(\App\Support\ThemeColors::hex(Setting::get('primary_color'), '#2563EB'), '#%02x%02x%02x');
        $source = $this->sourceImage();

        if ($source) {
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
            $box = (int) round($size * ($maskable ? 0.6 : 0.8));
            $w = imagesx($source);
            $h = imagesy($source);
            $ratio = min($box / $w, $box / $h);
            $nw = (int) round($w * $ratio);
            $nh = (int) round($h * $ratio);
            imagecopyresampled($canvas, $source, (int) (($size - $nw) / 2), (int) (($size - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
            imagedestroy($source);
        } else {
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, $r, $g, $b));
            $this->drawInitial($canvas, $size, $maskable);
        }

        ob_start();
        imagepng($canvas);
        imagedestroy($canvas);

        return (string) ob_get_clean();
    }

    private function sourceImage(): ?\GdImage
    {
        foreach (['logo', 'favicon'] as $key) {
            $path = Setting::get($key);
            if (! $path || ! Storage::disk('public')->exists($path)) {
                continue;
            }
            $image = @imagecreatefromstring(Storage::disk('public')->get($path));
            if ($image) {
                // Logo transparent : on aplatit sur fond blanc
                $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
                imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
                imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
                imagedestroy($image);

                return $flat;
            }
        }

        return null;
    }

    /** Sans logo : l'initiale de la boutique, dessinée avec la police intégrée agrandie. */
    private function drawInitial(\GdImage $canvas, int $size, bool $maskable): void
    {
        $letter = mb_strtoupper(mb_substr(Setting::get('site_name', 'B'), 0, 1));
        $letter = preg_match('/[A-Z0-9]/', $letter) ? $letter : 'B';
        $font = 5;
        $tile = imagecreatetruecolor(imagefontwidth($font), imagefontheight($font));
        $transparent = imagecolorallocatealpha($tile, 0, 0, 0, 127);
        imagealphablending($tile, false);
        imagefill($tile, 0, 0, $transparent);
        imagestring($tile, $font, 0, 0, $letter, imagecolorallocate($tile, 255, 255, 255));
        imagealphablending($canvas, true);
        $target = (int) ($size * ($maskable ? 0.4 : 0.55));
        $tw = (int) ($target * imagefontwidth($font) / imagefontheight($font));
        imagecopyresampled($canvas, $tile, (int) (($size - $tw) / 2), (int) (($size - $target) / 2), 0, 0, $tw, $target, imagesx($tile), imagesy($tile));
        imagedestroy($tile);
    }
}
