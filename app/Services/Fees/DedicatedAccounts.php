<?php

namespace App\Services\Fees;

use App\Models\DedicatedAccount;
use App\Models\Student;
use App\Services\Payments\Paystack;
use App\Support\Tenancy\CurrentSchool;

/** A Paystack dedicated (virtual) bank account per student: transfers to it are matched automatically. */
class DedicatedAccounts
{
    public function __construct(private Paystack $paystack, private CurrentSchool $current) {}

    public function provision(Student $student): DedicatedAccount
    {
        if ($existing = $student->dedicatedAccount) {
            return $existing;
        }

        $school = $this->current->get();
        $guardian = $student->guardians()->first();
        $email = $guardian?->email ?: 'student-'.strtolower($student->ulid).'@'.config('figureedu.domain');

        $customer = $this->paystack->createCustomer($email, $student->first_name, $student->last_name.' ('.$school->name.')', $guardian?->phone);
        $account = $this->paystack->createDedicatedAccount($customer['customer_code'], $school->setting('paystack_subaccount'));

        $record = DedicatedAccount::create([
            'student_id' => $student->id,
            'customer_code' => $customer['customer_code'],
            'bank_name' => $account['bank']['name'] ?? null,
            'account_number' => $account['account_number'] ?? null,
            'account_name' => $account['account_name'] ?? null,
            'status' => ($account['account_number'] ?? null) ? 'active' : 'pending',
        ]);

        activity()->performedOn($student)->event('dedicated_account')->log('Dedicated account created');

        return $record;
    }
}
