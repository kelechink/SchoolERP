<?php

namespace Tests\Feature\Setup;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class DataExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_proprietor_downloads_every_record_without_secrets_or_other_schools(): void
    {
        $school = $this->schoolWithStructure(['jss']);
        $other = $this->schoolWithStructure(['jss']);
        $owner = $this->schoolUser($school, 'proprietor');
        $owner->forceFill(['two_factor_secret' => 'TOPSECRET2FA'])->save();
        $this->inSchool($school, function () {
            Student::create(['admission_no' => 'A1', 'first_name' => 'Adaeze', 'last_name' => 'Obi', 'gender' => 'female', 'status' => 'active'])->forceFill(['practice_pin' => '9876'])->save();
            Expense::create(['expense_category_id' => ExpenseCategory::create(['name' => 'Diesel'])->id, 'spent_on' => today(), 'amount_kobo' => 500, 'payee' => 'Total station', 'method' => 'cash']);
        });
        $this->inSchool($other, fn () => Student::create(['admission_no' => 'B1', 'first_name' => 'Otherschool', 'last_name' => 'Child', 'gender' => 'male', 'status' => 'active']));

        $this->onSchool($school)->actingAs($owner);
        $this->get(route('data-export.show'))->assertRedirect(); // asks for the password first
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->get(route('dashboard'))->assertSee('Download school data');
        $this->get(route('data-export.show'))->assertOk()->assertSee('Download all data');

        $response = $this->post(route('data-export.download'))->assertOk()->assertDownload();
        $zip = new ZipArchive;
        $zip->open($response->getFile()->getPathname());
        $all = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $all .= $zip->getFromIndex($i);
        }
        $this->assertNotFalse($zip->locateName('students.csv'));
        $this->assertNotFalse($zip->locateName('expenses.csv'));
        $this->assertNotFalse($zip->locateName('README.txt'));
        $this->assertStringContainsString('Adaeze', $zip->getFromName('students.csv'));
        $this->assertStringContainsString('Total station', $zip->getFromName('expenses.csv'));
        $this->assertStringContainsString('proprietor', $zip->getFromName('user_roles.csv'));
        foreach (['Otherschool', 'TOPSECRET2FA', '9876', '$2y$'] as $secret) {
            $this->assertStringNotContainsString($secret, $all, "export must not contain {$secret}");
        }
        $this->assertDatabaseHas('activity_log', ['event' => 'data_exported', 'causer_id' => $owner->id]);

        $bursar = $this->schoolUser($school, 'bursar');
        $this->actingAs($bursar)->withSession(['auth.password_confirmed_at' => time()])->post(route('data-export.download'))->assertForbidden();
    }
}
