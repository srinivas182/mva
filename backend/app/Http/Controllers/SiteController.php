<?php

namespace App\Http\Controllers;

use App\Services\Site\Pages;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The public website: fast server-rendered pages, built from blocks. */
class SiteController extends Controller
{
    public function home(Pages $pages): Response
    {
        return $this->render($pages, 'home');
    }

    /** Any other published page made in the page builder (Sprint 8B): /about, /fees … */
    public function page(Pages $pages, string $slug): Response
    {
        abort_unless(preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) && $slug !== 'home', 404);

        return $this->render($pages, $slug);
    }

    public function fallback(Request $request, Pages $pages): Response
    {
        $slug = trim($request->path(), '/');
        abort_unless($request->isMethod('GET') && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug), 404);

        return $this->page($pages, $slug);
    }

    private function render(Pages $pages, string $slug): Response
    {
        $page = $pages->find($slug);
        abort_unless($page !== null, 404);

        return response()->view('site.page', ['page' => $page, 'blocks' => $pages->blocks($page)] + $pages->links())
            ->header('Cache-Control', 'public, max-age=300')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
