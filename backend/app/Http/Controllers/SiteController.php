<?php

namespace App\Http\Controllers;

use App\Services\Site\Pages;
use Illuminate\Http\Response;

/** The public website: fast server-rendered pages, built from blocks. */
class SiteController extends Controller
{
    public function home(Pages $pages): Response
    {
        $page = $pages->find('home');
        abort_unless($page !== null, 404);

        return response()->view('site.page', ['page' => $page, 'blocks' => $pages->blocks($page)] + $pages->links())
            ->header('Cache-Control', 'public, max-age=300')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
