<?php

namespace App\Services\DataExport;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use ZipArchive;

/**
 * Everything a school has put into FigureEdu, as one CSV per table in a ZIP,
 * so it is never locked in. Every table with a school_id is included, plus
 * the two student link tables. Passwords, login codes, PINs, security keys
 * and payment gateway payloads are left out, as are internal tables (sign-in
 * devices, raw GPS pings, AI search indexes, webhook receipts).
 */
class SchoolDataExport
{
    public const SKIP_TABLES = ['login_codes', 'user_devices', 'support_sessions', 'webhook_events', 'sync_receipts', 'knowledge_chunks',
        'ai_tool_calls', 'model_has_permissions', 'model_has_roles', 'whatsapp_accounts', 'bus_locations', 'chat_reads'];

    public const SKIP_COLUMNS = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'practice_pin', 'pin',
        'pickup_code', 'gateway_data', 'trust_token_hash'];

    /** @return list<string> tables in the export */
    public function tables(): array
    {
        $tables = collect(Schema::getTables())->pluck('name')
            ->filter(fn ($t) => ! in_array($t, self::SKIP_TABLES, true) && Schema::hasColumn($t, 'school_id'))
            ->sort()->values()->all();

        return array_merge($tables, ['discount_student', 'optional_fee_student']);
    }

    /** Build the ZIP and return its path. The caller deletes it. */
    public function build(School $school): string
    {
        $path = tempnam(sys_get_temp_dir(), 'export').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export file.');
        }

        $counts = [];
        $zip->addFromString('school.csv', $this->csv([collect((array) DB::table('schools')->where('id', $school->id)->first())
            ->except(['deleted_at'])->all()]));
        $zip->addFromString('user_roles.csv', $this->csv(DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.school_id', $school->id)->get(['model_has_roles.model_id as user_id', 'roles.name as role'])->map(fn ($r) => (array) $r)->all()));

        foreach ($this->tables() as $table) {
            $query = DB::table($table);
            in_array($table, ['discount_student', 'optional_fee_student'], true)
                ? $query->whereIn('student_id', DB::table('students')->where('school_id', $school->id)->select('id'))
                : $query->where('school_id', $school->id);
            $columns = array_values(array_diff(Schema::getColumnListing($table), self::SKIP_COLUMNS));
            $rows = $query->orderBy($columns[0])->get($columns)->map(fn ($r) => (array) $r)->all();
            $counts[$table] = count($rows);
            $zip->addFromString($table.'.csv', $this->csv($rows, $columns));
        }

        $zip->addFromString('README.txt', $this->readme($school, $counts));
        $zip->close();

        return $path;
    }

    private function csv(array $rows, ?array $columns = null): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        $columns ??= array_keys($rows[0] ?? []);
        fputcsv($out, $columns);
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn ($c) => is_scalar($row[$c] ?? null) || ($row[$c] ?? null) === null ? $row[$c] ?? null : json_encode($row[$c]), $columns));
        }
        rewind($out);

        return stream_get_contents($out);
    }

    private function readme(School $school, array $counts): string
    {
        $lines = collect($counts)->filter()->map(fn ($n, $t) => str_pad($t.'.csv', 34).$n.' rows')->join("\n");

        return <<<TXT
{$school->name}: all school data from FigureEdu
Exported {$this->now()} (Africa/Lagos)

One CSV file per table, UTF-8, opens in Excel or Google Sheets.
Columns ending in _id point to the id column of another file
(for example invoices.student_id is students.id).
Money columns ending in _kobo are in kobo: divide by 100 for naira.

Left out for security: passwords, login codes, practice and CBT PINs,
two-step login secrets, WhatsApp keys and payment gateway payloads.
Uploaded files (photos, receipts, documents) are listed by their path;
ask Figuraid support for a copy of the files themselves.

Files with data:
{$lines}
TXT;
    }

    private function now(): string
    {
        return now()->timezone(config('figureedu.timezone'))->format('j M Y, g:ia');
    }
}
