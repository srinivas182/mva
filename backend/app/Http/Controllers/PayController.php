<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\Checkout;
use App\Services\Billing\Invoices;
use App\Services\Billing\Razorpay;
use App\Services\Billing\RazorpayX;
use App\Services\Billing\Webhooks;
use App\Services\Partners\Payouts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The hosted checkout page (opened from the app through a 30-minute signed link), its success
 * call, Razorpay's webhook, and invoice PDFs (10-minute signed links).
 */
class PayController extends Controller
{
    public function show(Request $request, Payment $payment, Checkout $checkout): View
    {
        abort_if(in_array($payment->status, ['failed', 'refunded'], true), 410);

        return view('billing.checkout', ['p' => $checkout->page($payment), 'back' => (string) $request->query('back', 'mayura://plans')]);
    }

    public function confirm(Request $request, Payment $payment, Checkout $checkout): JsonResponse
    {
        $data = $request->validate([
            'razorpay_payment_id' => ['required', 'string', 'max:40'],
            'razorpay_signature' => ['required', 'string', 'max:200'],
        ]);
        $payment = $checkout->confirm($payment, $data);

        return response()->json(['status' => $payment->status, 'invoice' => $payment->invoice?->number]);
    }

    public function webhook(Request $request, Razorpay $razorpay, Webhooks $webhooks): JsonResponse
    {
        if (! $razorpay->webhookSignatureValid($request->getContent(), (string) $request->header('X-Razorpay-Signature'))) {
            return response()->json(['message' => 'bad signature'], 400);
        }

        return response()->json(['result' => $webhooks->handle((array) $request->json()->all())]);
    }

    /** Sprint 9D: RazorpayX events (partner payouts and bank checks). */
    public function payoutWebhook(Request $request, RazorpayX $x, Payouts $payouts): JsonResponse
    {
        if (! $x->webhookSignatureValid($request->getContent(), (string) $request->header('X-Razorpay-Signature'))) {
            return response()->json(['message' => 'bad signature'], 400);
        }

        return response()->json(['result' => $payouts->webhook((array) $request->json()->all())]);
    }

    public function invoice(Invoice $invoice, Invoices $invoices): Response
    {
        $name = str_replace('/', '-', $invoice->number).'.pdf';

        return response($invoices->pdf($invoice), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$name}\""]);
    }
}
