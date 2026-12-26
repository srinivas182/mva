<?php

namespace App\Http\Controllers;

use App\Models\Integration;
use App\Services\Identity\Phone;
use App\Services\Messaging\ParentBot;
use App\Services\Messaging\StudentWhatsapp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * Meta's WhatsApp webhook (Sprint 7D): the verification handshake, then students' (Sprint 23A) and parents' replies. Every
 * delivery is checked against the app secret; only text and quick-reply button messages are read.
 */
class WhatsappWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $token = (string) (Integration::active(Integration::KIND_WHATSAPP)?->credentials['verify_token'] ?? '');
        $ok = $request->query('hub_mode') === 'subscribe' && $token !== '' && hash_equals($token, (string) $request->query('hub_verify_token'));

        return $ok ? response((string) $request->query('hub_challenge'), 200) : response('Forbidden', 403);
    }

    public function receive(Request $request, ParentBot $bot, StudentWhatsapp $students): JsonResponse
    {
        $secret = (string) (Integration::active(Integration::KIND_WHATSAPP)?->credentials['app_secret'] ?? '');
        $signature = (string) $request->header('X-Hub-Signature-256');
        if ($secret === '' || ! hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $signature)) {
            return response()->json(['message' => 'bad signature'], 403);
        }
        $handled = 0;
        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                foreach ((array) ($change['value']['messages'] ?? []) as $m) {
                    $text = match ($m['type'] ?? '') {
                        'text' => $m['text']['body'] ?? '',
                        'button' => $m['button']['text'] ?? '',
                        'interactive' => $m['interactive']['button_reply']['title'] ?? '',
                        default => '',
                    };
                    $phone = Phone::normalise('+'.ltrim((string) ($m['from'] ?? ''), '+'));
                    if ($phone && $text !== '') {
                        try {
                            // Sprint 23A: a student on WhatsApp first (question of the day, 5 a day), else a parent.
                            if (! $students->inbound($phone, (string) $text)) {
                                $bot->inbound($phone, (string) $text);
                            }
                            $handled++;
                        } catch (Throwable $e) {
                            report($e); // Meta retries on errors; one bad message must not block the rest
                        }
                    }
                }
            }
        }

        return response()->json(['handled' => $handled]); // always 200 so Meta does not retry what was handled
    }
}
