<?php

namespace Tests\Feature\Inventory;

use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\ItemVariant;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Services\Inventory\StockLedger;
use App\Services\People\StudentRegistrar;
use App\Services\Portal\LoginCodes;
use Illuminate\Support\Facades\Queue;

/**
 * A Complete-plan school with a storekeeper, a bursar and one family
 * (Mrs Obi, mother of Ada in JSS 1). Stock: 10 JSS 1 maths textbooks at
 * ₦4,000 (cost ₦3,000) and 5 shirts in size 10 at ₦6,000 (cost ₦4,500).
 */
trait InventoryFixture
{
    protected School $school;

    protected User $storekeeper;

    protected User $bursar;

    protected Student $ada;

    protected Guardian $obi;

    protected ItemVariant $maths;

    protected ItemVariant $shirt;

    protected function buildStore(): void
    {
        Queue::fake();
        $this->school = $this->schoolWithStructure(['jss'], ['plan' => 'complete', 'name' => 'Greenfield Academy']);
        $this->storekeeper = $this->schoolUser($this->school, 'storekeeper');
        $this->bursar = $this->schoolUser($this->school, 'bursar');

        $this->inSchool($this->school, function () {
            $arm = ClassArm::whereHas('schoolClass', fn ($q) => $q->where('name', 'JSS 1'))->firstOrFail();
            $this->ada = app(StudentRegistrar::class)->register(['first_name' => 'Ada', 'last_name' => 'Obi', 'gender' => 'female'], $arm, [['name' => 'Mrs Ngozi Obi', 'phone' => '08031111111']]);
            $this->obi = $this->ada->guardians()->first();

            InventoryCategory::ensureDefaults();
            $books = InventoryCategory::where('name', 'Textbooks')->first();
            $uniforms = InventoryCategory::where('name', 'Uniforms')->first();
            $this->maths = InventoryItem::create(['inventory_category_id' => $books->id, 'name' => 'New General Mathematics JSS 1'])
                ->variants()->create(['label' => 'Standard', 'school_class_id' => $arm->school_class_id, 'unit_cost_kobo' => 300_000, 'price_kobo' => 400_000, 'reorder_level' => 3]);
            $this->shirt = InventoryItem::create(['inventory_category_id' => $uniforms->id, 'name' => 'School shirt'])
                ->variants()->create(['label' => 'Size 10', 'unit_cost_kobo' => 450_000, 'price_kobo' => 600_000, 'reorder_level' => 2]);

            $ledger = app(StockLedger::class);
            $ledger->move($this->maths, 10, 'opening', $this->storekeeper);
            $ledger->move($this->shirt, 5, 'opening', $this->storekeeper);
        });
        $this->onSchool($this->school);
    }

    protected function parentUser(): User
    {
        return $this->inSchool($this->school, fn () => app(LoginCodes::class)->userFor($this->obi->phone));
    }

    protected function fresh(ItemVariant $variant): ItemVariant
    {
        return $this->inSchool($this->school, fn () => $variant->fresh());
    }
}
