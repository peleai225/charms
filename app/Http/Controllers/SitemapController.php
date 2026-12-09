<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function index(): Response
    {
        $products = Product::where('status', 'active')->select(['slug', 'updated_at'])->get();
        $categories = Category::where('is_active', true)->select(['slug', 'updated_at'])->get();

        $schoolLists = \App\Models\SchoolList::active()->select(['id', 'updated_at'])->get();

        $content = view('sitemap', compact('products', 'categories', 'schoolLists'))->render();

        return response($content, 200)
            ->header('Content-Type', 'application/xml; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=86400'); // cache 24h
    }

    /** robots.txt propre à chaque domaine : pages privées exclues, plan du site indiqué. */
    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /superadmin',
            'Disallow: /panier',
            'Disallow: /commander',
            'Disallow: /checkout',
            'Disallow: /mon-compte',
            '',
            'Sitemap: '.route('sitemap'),
        ];

        return response(implode("\n", $lines)."\n", 200)->header('Content-Type', 'text/plain; charset=utf-8');
    }
}
