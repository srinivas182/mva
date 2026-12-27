<?php

namespace App\Http\Middleware;

use App\Services\Identity\Phone;
use App\Services\Security\MalwareScanner;
use App\Services\Security\SecurityEvents;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprint 26C: every uploaded file, on every route (student photos, OMR sheets, contributor files, KYC
 * documents, past papers, site pictures, 3D models), is scanned before any controller sees it.
 * An infected file is refused and HQ is alerted; if the scanner is down, the upload waits.
 */
class ScanUploads
{
    public function __construct(private readonly MalwareScanner $scanner, private readonly SecurityEvents $events) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->scanner->enabled()) {
            return $next($request);
        }
        $files = [];
        $walk = function ($v) use (&$walk, &$files) {
            if ($v instanceof UploadedFile) {
                $files[] = $v;
            } elseif (is_array($v)) {
                array_map($walk, $v);
            }
        };
        array_map($walk, $request->allFiles());
        foreach ($files as $file) {
            if (! $file->isValid()) {
                continue; // the controller's validation reports it
            }
            $r = $this->scanner->scan($file->getRealPath());
            if ($r['result'] === 'clean') {
                continue;
            }
            $who = $request->user()?->email ?? ($request->user()?->phone ? Phone::mask((string) $request->user()->phone) : null);
            if ($r['result'] === 'infected') {
                @unlink($file->getRealPath());
                $this->events->record('upload.infected', 'alert', $request->ip(), $who, ['path' => $request->path(), 'signature' => $r['signature'], 'name' => mb_substr($file->getClientOriginalName(), 0, 120)]);

                return $this->refuse($request, 422, 'This file was refused because it contains harmful software. Please send a different file.');
            }
            $this->events->record('upload.scanner_down', 'alert', $request->ip(), $who, ['path' => $request->path()]);

            return $this->refuse($request, 503, 'Uploads are paused for a few minutes while we check files. Please try again shortly.');
        }

        return $next($request);
    }

    private function refuse(Request $request, int $status, string $message): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $message, 'errors' => ['file' => [$message]]], $status);
        }

        return back()->withErrors(['file' => $message])->with('error', $message);
    }
}
