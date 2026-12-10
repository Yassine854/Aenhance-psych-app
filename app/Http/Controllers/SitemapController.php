<?php

namespace App\Http\Controllers;

use App\Support\PublicSeoPages;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function index(): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        foreach (array_keys(PublicSeoPages::TITLES) as $routeName) {
            $xml .= '  <url><loc>' . e(route($routeName)) . "</loc></url>\n";
        }

        return response($xml . "</urlset>\n")->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        return response("User-agent: *\nDisallow:\nSitemap: " . route('sitemap') . "\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
