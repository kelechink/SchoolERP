<?php

namespace App\Console\Commands;

use App\Services\Assistant\Llm\ModelChain;
use App\Services\Study\LanguageCheck;
use App\Services\Study\StudyHelper;
use App\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Before go-live: send sample questions in each language to the real AI and write a sheet for a native speaker to mark. */
class StudyCheck extends Command
{
    protected $signature = 'figureedu:study-check
        {--languages= : Comma-separated codes (en,pcm,yo,ig,ha); default all}
        {--class=JSS 2 : The class the AI is told the pupil is in}
        {--dry : List the questions without calling the AI}';

    protected $description = 'Try the AI study helper with real keys in every language and write a review sheet';

    public function handle(LanguageCheck $check): int
    {
        $languages = $this->option('languages') ? array_map('trim', explode(',', $this->option('languages'))) : array_keys(StudyHelper::LANGUAGES);
        if ($bad = array_diff($languages, array_keys(LanguageCheck::CASES))) {
            $this->error('Unknown language: '.implode(', ', $bad).'. Use '.implode(', ', array_keys(LanguageCheck::CASES)).'.');

            return self::INVALID;
        }

        if ($this->option('dry')) {
            foreach ($languages as $lang) {
                foreach (LanguageCheck::CASES[$lang] as $case => $q) {
                    $this->line(StudyHelper::LANGUAGES[$lang]." · {$case}: {$q}");
                }
            }

            return self::SUCCESS;
        }

        $model = ModelChain::forStudents();
        if (! $model) {
            $this->error('No AI provider that may serve children is set up. Add ANTHROPIC_API_KEY to .env (the pupil model is set by STUDY_MODEL), then run this again.');

            return self::FAILURE;
        }

        $this->info('Sending '.count($languages) * 3 .' questions to '.$model->name().' as a '.$this->option('class').' pupil...');
        $rows = $check->run($model, (string) $this->option('class'), $languages, fn ($r) => $this->line(str_pad($r['language'].' · '.$r['case'], 22).$r['auto_verdict']));

        $path = 'study-check/'.now()->format('Y-m-d-His').'.csv';
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel opens Yoruba, Igbo and Hausa letters correctly
        fputcsv($out, array_keys($rows[0]));
        foreach ($rows as $r) {
            fputcsv($out, $r);
        }
        rewind($out);
        Storage::put($path, stream_get_contents($out));

        $failed = collect($rows)->filter(fn ($r) => ! str_starts_with($r['auto_verdict'], 'PASS'))->count();
        $this->newLine();
        $this->line('Cost: '.Money::format(collect($rows)->sum('cost_kobo')));
        $this->line('Review sheet: '.Storage::path($path));
        $this->line('Ask a speaker of each language to fill in reviewer_ok (yes/no) and reviewer_note. See README: "Checking languages before go-live".');
        $failed ? $this->warn("{$failed} of ".count($rows).' need attention.') : $this->info('All automatic checks passed. A person still needs to read the replies.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
