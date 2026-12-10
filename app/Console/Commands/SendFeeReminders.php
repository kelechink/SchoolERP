<?php

namespace App\Console\Commands;

use App\Http\Controllers\Fees\DebtorsController;
use App\Http\Controllers\Fees\PayController;
use App\Models\Instalment;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\School;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\Templates;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

/**
 * Daily: a fee reminder with a pay link to the parents of each student who
 * owes, at most once per family per fee_reminder_interval_days, and sooner
 * when an instalment falls due within three days. Quiet hours and STOP are
 * handled by the Messenger.
 */
class SendFeeReminders extends Command
{
    protected $signature = 'figureedu:fee-reminders {--school= : Only this school (slug)}';

    protected $description = 'Send fee reminders to parents with outstanding balances';

    public function handle(CurrentSchool $current, Messenger $messenger): int
    {
        $schools = School::where('status', School::STATUS_ACTIVE)->when($this->option('school'), fn ($q, $slug) => $q->where('slug', $slug))->get();

        foreach ($schools as $school) {
            if (! $school->hasModule('reminders') || ! $school->setting('fee_reminders')) {
                continue;
            }
            $sent = $current->run($school, function () use ($school, $messenger) {
                URL::forceRootUrl((parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.$school->platformHost());
                $interval = (int) $school->setting('fee_reminder_interval_days');
                $count = 0;

                foreach (DebtorsController::rows() as $row) {
                    $student = $row['student'];
                    $invoice = Invoice::with('lines')->where('student_id', $student->id)->open()->latest('id')->first();
                    if (! $invoice) {
                        continue;
                    }
                    $dueSoon = Instalment::where('invoice_id', $invoice->id)->whereBetween('due_on', [today(), today()->addDays(3)])->orderBy('due_on')->first();

                    foreach ($student->guardians->unique('phone') as $guardian) {
                        $recent = Message::where(['to' => $guardian->phone, 'kind' => 'fee_reminder', 'student_id' => $student->id])
                            ->where('created_at', '>=', now()->subDays($dueSoon ? 3 : $interval))->exists();
                        if ($recent) {
                            continue;
                        }
                        $messenger->send($guardian->phone, Templates::render('fee_reminder', [
                            'student' => $student->first_name, 'balance' => Money::format($row['balance']), 'school' => $school->name,
                            'instalment' => $dueSoon ? ' An instalment of '.Money::format($dueSoon->amount_kobo).' is due on '.$dueSoon->due_on->format('j M').'.' : '',
                            'link' => PayController::link($invoice),
                        ]), 'fee_reminder', ['guardian_id' => $guardian->id, 'student_id' => $student->id]);
                        $count++;
                    }
                }
                URL::forceRootUrl(null);

                return $count;
            });
            $this->line("{$school->name}: {$sent} reminder(s) queued.");
        }

        return self::SUCCESS;
    }
}
