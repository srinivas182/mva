<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Models\Payment;
use App\Models\Student;
use App\Services\Billing\Access;
use App\Services\Billing\Checkout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Sprint 9A: students pay on the website only. A signed 7-day link (sent by WhatsApp or SMS, never
 * shown in the phone app) opens this page, where a student or parent picks a plan and pays without
 * signing in. The link only lets someone pay for this one student; it shows the first name only.
 */
class PayPlansController extends Controller
{
    public function show(Request $request, Student $student, Checkout $checkout, Access $access): View
    {
        abort_if($student->status === 'deleted', 410);

        return view('billing.plans', [
            'name' => trim(strtok((string) $student->name, ' ') ?: '') ?: null,
            'packages' => $checkout->packagesFor($student)->map->toApi()->all(),
            'access' => $access->status($student),
            'states' => array_keys(config('billing.states')),
            'state' => $student->profile?->state,
            'action' => $request->fullUrl(),
        ]);
    }

    public function start(Request $request, Student $student, Checkout $checkout): RedirectResponse
    {
        abort_if($student->status === 'deleted', 410);
        $data = $request->validate([
            'package_id' => ['required', 'integer'],
            'state' => ['required', 'string', Rule::in(array_keys(config('billing.states')))],
        ], ['state.required' => 'Choose your state (it decides the GST on the invoice).']);
        try {
            $go = $checkout->start($student, Package::query()->findOrFail($data['package_id']), $data['state'], route('pay.done'));
        } catch (ValidationException|HttpException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['package_id' => 'Payments are busy right now. Please try again in a minute.']);
        }

        return redirect()->away($go['url']);
    }

    /** Where the website checkout returns. Says only whether that payment went through. */
    public function done(Request $request): View
    {
        $payment = Payment::query()->find((int) $request->query('paid'));

        return view('billing.done', ['paid' => $payment?->status === 'paid']);
    }
}
