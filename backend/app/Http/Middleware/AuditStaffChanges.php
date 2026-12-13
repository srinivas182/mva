<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sprint 8C: every change HQ, reviewers and experts make is recorded (who, what, when, from where):
 * the route, the records it touched and the fields sent. Secrets, payout details and passwords are
 * never stored, only the names of the fields that changed. The log cannot be edited from the app.
 */
class AuditStaffChanges
{
    private const SECRET = '/key|secret|token|password|pan|account|ifsc|upi|gstin|code|answer|note|body|blocks|svg|image|photo|file/i';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();
        // Refused: an error status, or validation errors flashed by this request (not ones left from the last one).
        $failed = $response->getStatusCode() >= 400 || ($request->hasSession() && in_array('errors', (array) $request->session()->get('_flash.new', []), true));
        if (! $user || in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) || $failed) {
            return $response; // reading, or a change that was refused, is not recorded
        }
        $route = $request->route();
        $subjects = [];
        foreach ((array) $route?->parameters() as $name => $value) {
            $subjects[$name] = $value instanceof Model ? $value->getKey() : (is_scalar($value) ? $value : null);
        }
        $fields = [];
        foreach ($request->except(['_token', '_method']) as $k => $v) {
            $fields[$k] = ! is_scalar($v) || preg_match(self::SECRET, (string) $k) ? '(changed)' : mb_substr((string) $v, 0, 80);
        }
        AuditLog::record('staff.'.($route?->getName() ?? $request->path()), null, ['subjects' => $subjects, 'fields' => $fields, 'method' => $request->method()], 'user', $user->id);

        return $response;
    }
}
