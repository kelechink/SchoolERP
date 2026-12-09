<?php

namespace App\Services\Imports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Base for spreadsheet imports. Every row is validated first; if any row has
 * an error, nothing is saved and the errors are listed by row number.
 */
abstract class Importer
{
    /** @var array<int, list<string>> row number => messages */
    protected array $errors = [];

    abstract public function label(): string;

    /** @return list<string> column headings, in template order */
    abstract public function headings(): array;

    /** @return list<list<string>> example rows for the template */
    abstract public function examples(): array;

    /** @return array<string, mixed> validation rules for one row */
    abstract protected function rules(): array;

    /** Extra per-row checks after rules pass. Return messages. */
    protected function check(array $row, int $line): array
    {
        return [];
    }

    abstract protected function save(array $row): void;

    /** @return array<int, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Validate every row; save all only if all are valid.
     *
     * @param  Collection<int, Collection|array>  $rows  rows keyed by heading
     */
    public function run(Collection $rows): int
    {
        $this->errors = [];
        $clean = [];
        $line = 1; // heading row

        foreach ($rows as $row) {
            $line++;
            $row = $this->normalize(collect($row)->all());

            if (collect($row)->filter(fn ($v) => $v !== null && $v !== '')->isEmpty()) {
                continue; // blank line
            }

            $validator = Validator::make($row, $this->rules(), [], $this->attributeNames());
            $messages = $validator->fails() ? $validator->errors()->all() : $this->check($row, $line);

            if ($messages) {
                $this->errors[$line] = $messages;
            } else {
                $clean[] = $row;
            }
        }

        if ($this->errors) {
            return 0;
        }

        if (! $clean) {
            $this->errors[0] = ['The file has no rows to import.'];

            return 0;
        }

        DB::transaction(function () use ($clean) {
            foreach ($clean as $row) {
                $this->save($row);
            }
        });

        return count($clean);
    }

    /** @return array<string, string> */
    protected function attributeNames(): array
    {
        return collect($this->headings())->mapWithKeys(fn ($h) => [$h => str_replace('_', ' ', $h)])->all();
    }

    protected function normalize(array $row): array
    {
        $out = [];

        foreach ($this->headings() as $heading) {
            $value = $row[$heading] ?? null;
            $out[$heading] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
        }

        return $out;
    }

    /** Excel stores dates as serial numbers; accept those and common text formats. */
    protected function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'j/n/Y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, (string) $value);
            } catch (\Throwable) {
                continue;
            }
            if ($date && $date->format($format) === (string) $value) {
                return $date->toDateString();
            }
        }

        return null;
    }
}
