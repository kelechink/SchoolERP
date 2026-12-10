<?php

namespace App\Http\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\SchoolClass;
use App\Services\Admissions\Admissions;
use App\Services\Payments\Paystack;
use App\Support\Phone;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** The public admission form on the school's address, and the applicant's tracking page (signed link, no login). */
class ApplyController extends Controller
{
    public function __construct(private Admissions $admissions, private CurrentSchool $current) {}

    public function create(): View
    {
        $school = $this->current->get();

        return view('admissions.apply', [
            'open' => (bool) $school->setting('admissions.open', true),
            'classes' => SchoolClass::orderBy('level')->pluck('name', 'id'),
            'fee' => $this->admissions->formFeeKobo(),
            'intro' => $school->setting('admissions.intro'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->current->get()->setting('admissions.open', true), 403, 'Applications are closed.');
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'other_names' => ['nullable', 'string', 'max:60'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:'.now()->subYears(25)->toDateString()],
            'school_class_id' => ['required', Rule::exists('school_classes', 'id')->where('school_id', $this->current->id())],
            'previous_school' => ['nullable', 'string', 'max:150'],
            'parent_name' => ['required', 'string', 'max:120'],
            'parent_phone' => ['required', 'string', 'max:20', function ($attr, $value, $fail) {
                if (! Phone::normalize($value)) {
                    $fail('Enter a Nigerian phone number, e.g. 0803 123 4567.');
                }
            }],
            'parent_email' => ['nullable', 'email', 'max:150'],
            'relationship' => ['required', Rule::in(['mother', 'father', 'guardian', 'parent', 'other'])],
            'address' => ['nullable', 'string', 'max:255'],
            'medical_notes' => ['nullable', 'string', 'max:1000'],
            'applicant_notes' => ['nullable', 'string', 'max:1000'],
            'documents' => ['array', 'max:3'],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'consent' => ['accepted'],
            'website' => ['prohibited'], // honeypot
        ], ['consent.accepted' => 'Please agree to the privacy notice to apply.']);

        $docs = [];
        foreach ($request->file('documents', []) as $file) {
            $docs[] = ['path' => $file->store('admissions/'.$this->current->id(), 'local'), 'name' => Str::limit($file->getClientOriginalName(), 80, '')];
        }
        $application = $this->admissions->submit(collect($data)->except(['documents', 'consent', 'website'])->all() + ['documents' => $docs]);

        return redirect()->to($application->trackingUrl())->with('status', 'Application received. Keep this page: it shows your application\'s progress. We have also sent the link to your phone.');
    }

    public function status(Application $application): View
    {
        return view('admissions.status', ['application' => $application->load('schoolClass', 'offerArm.schoolClass'), 'online' => $this->current->get()->hasModule('online_payments')]);
    }

    public function pay(Request $request, Application $application, Paystack $paystack): RedirectResponse
    {
        abort_unless($application->status === 'pending_fee' && $this->current->get()->hasModule('online_payments'), 422);
        $school = $this->current->get();
        $reference = 'FEA-'.Str::upper(Str::ulid());
        $application->update(['fee_reference' => $reference]);
        try {
            $init = $paystack->initialize($application->parent_email ?: $school->email, $application->fee_kobo, $reference, route('apply.callback'),
                ['school' => $school->slug, 'application' => $application->number], $school->setting('paystack_subaccount'));
        } catch (RuntimeException $e) {
            report($e);

            return back()->with('error', 'Online payment is not available right now. Please try again shortly, or pay at the school.');
        }

        return redirect()->away($init['authorization_url']);
    }

    public function callback(Request $request, Paystack $paystack): RedirectResponse
    {
        $application = Application::where('fee_reference', (string) $request->query('reference', ''))->firstOrFail();
        if (! $application->fee_paid_at) {
            try {
                $data = $paystack->verify($application->fee_reference);
                if (($data['status'] ?? null) === 'success' && (int) $data['amount'] >= $application->fee_kobo) {
                    $this->admissions->feePaid($application, 'paystack');
                }
            } catch (RuntimeException $e) {
                report($e);
            }
        }

        return redirect()->to($application->trackingUrl())->with('status', $application->fresh()->fee_paid_at ? 'Form fee paid. Thank you.' : 'We could not confirm the payment yet. If you were charged, it will show here shortly.');
    }

    public function accept(Application $application): RedirectResponse
    {
        try {
            $this->admissions->accept($application);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Thank you. The school has been told you accept the offer and will confirm the admission.');
    }

    public function offerLetter(Application $application): Response
    {
        abort_unless(in_array($application->status, ['offered', 'admitted'], true), 404);

        return Pdf::loadView('pdf.offer-letter', ['application' => $application->load('offerArm.schoolClass', 'decider'), 'school' => $this->current->get()])
            ->stream('offer-'.Str::slug($application->fullName()).'.pdf');
    }
}
