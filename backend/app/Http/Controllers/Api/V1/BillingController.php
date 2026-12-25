<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use App\Services\Billing\Access;
use App\Services\Billing\Checkout;
use App\Services\Billing\Codes;
use App\Services\Billing\Razorpay;
use App\Services\Billing\Referrals;
use App\Services\College\Batches;
use App\Services\College\Groups;
use App\Services\Partners\Seats;
use App\Services\Partners\Sponsorships;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** The student's plan: status, packages, checkout, invoices, codes and cancelling auto-renew. */
class BillingController extends Controller
{
    public function status(Request $request, Access $access): JsonResponse
    {
        app(Sponsorships::class)->claim($request->user()); // Sprint 11: a number the college listed starts here

        return response()->json(['access' => $access->status($request->user())]);
    }

    public function packages(Request $request, Checkout $checkout, Access $access): JsonResponse
    {
        $student = $request->user();

        return response()->json([
            'packages' => $checkout->packagesFor($student)->map->toApi()->all(),
            'states' => array_keys(config('billing.states')),
            'state' => $student->profile?->state,
            'access' => $access->status($student),
        ]);
    }

    public function checkout(Request $request, Checkout $checkout): JsonResponse
    {
        $data = $request->validate([
            'package_id' => ['required', 'integer'], 'state' => ['required', 'string', Rule::in(array_keys(config('billing.states')))],
            'back' => ['nullable', 'string', 'max:300'],
        ]);
        $package = Package::query()->findOrFail($data['package_id']);
        try {
            return response()->json($checkout->start($request->user(), $package, $data['state'], $data['back'] ?? null));
        } catch (ValidationException|HttpException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Payments are busy right now. Please try again in a minute.'], 503);
        }
    }

    /** The app polls this after the checkout page closes. */
    public function payment(Request $request, Payment $payment, Access $access): JsonResponse
    {
        abort_unless($payment->student_id === $request->user()->id, 404);

        return response()->json(['status' => $payment->status, 'invoice' => $payment->invoice?->toApi(), 'access' => $access->status($request->user())]);
    }

    public function invoices(Request $request): JsonResponse
    {
        return response()->json(['invoices' => Invoice::query()->where('student_id', $request->user()->id)->latest('id')->limit(50)->get()->map->toApi()->all()]);
    }

    /** A 10-minute link the phone's browser can open to download the PDF. */
    public function invoiceLink(Request $request, Invoice $invoice): JsonResponse
    {
        abort_unless($invoice->student_id === $request->user()->id, 404);

        return response()->json(['url' => URL::temporarySignedRoute('invoices.pdf', now()->addMinutes(10), ['invoice' => $invoice->id])]);
    }

    public function redeem(Request $request, Codes $codes, Access $access, Referrals $referrals): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30'], 'college_id' => ['nullable', 'string', 'max:40']]);
        if (Sponsorships::looksLikeCollege($data['code'])) { // Sprint 11: the college confirms its students
            $c = app(Sponsorships::class)->join($request->user(), $data['code']);

            return response()->json(['college' => $c, 'access' => $access->status($request->user())]);
        }
        if (Groups::looksLikeGroup($data['code'])) { // Sprint 10D: a friend's study group
            $g = app(Groups::class)->joinFriends($request->user(), $data['code']);

            return response()->json(['group' => ['id' => $g->id, 'name' => $g->name], 'access' => $access->status($request->user())]);
        }
        if (Batches::looksLikeBatch($data['code'])) { // Sprint 10A: a class code from a college
            $batches = app(Batches::class);
            $m = $batches->join($request->user(), $data['code'], $data['college_id'] ?? null);

            return response()->json(['batch' => collect($batches->forStudent($request->user()))->firstWhere('id', $m->id), 'access' => $access->status($request->user())]);
        }
        if (Seats::looksLikeSeat($data['code'])) { // Sprint 9C: a seat from a school or partner
            $r = app(Seats::class)->redeem($request->user(), $data['code']);

            return response()->json(['redeemed' => $r, 'access' => $access->status($request->user())]);
        }
        if (Referrals::looksLikeReferral($data['code'])) {
            $r = $referrals->apply($request->user(), $data['code']);

            return response()->json(['invited' => $r, 'access' => $access->status($request->user())]);
        }

        return response()->json(['redeemed' => $codes->redeem($request->user(), $data['code'], $access), 'access' => $access->status($request->user())]);
    }

    /** The student's own invite code and what it has earned. */
    public function referrals(Request $request, Referrals $referrals): JsonResponse
    {
        return response()->json(['invite' => $referrals->summary($request->user())]);
    }

    /** Stops auto-renew; the time already paid for stays. */
    public function cancel(Request $request, Razorpay $razorpay, Access $access): JsonResponse
    {
        $sub = Subscription::query()->where('student_id', $request->user()->id)->where('renews', true)->whereIn('status', ['active', 'past_due', 'pending'])->latest('id')->firstOrFail();
        if ($sub->razorpay_subscription_id) {
            try {
                $razorpay->cancelSubscription($sub->razorpay_subscription_id);
            } catch (Throwable $e) {
                report($e);

                return response()->json(['message' => 'Could not reach Razorpay. Please try again in a minute.'], 503);
            }
        }
        $sub->update(['renews' => false, 'status' => $sub->ends_at ? 'cancelled' : 'ended', 'cancelled_at' => now()]);

        return response()->json(['access' => $access->status($request->user())]);
    }
}
