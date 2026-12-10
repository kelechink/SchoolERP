<?php

namespace Tests\Feature\Tenancy;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Application;
use App\Models\Appraisal;
use App\Models\Assignment;
use App\Models\Bus;
use App\Models\BusAssignment;
use App\Models\BusRoute;
use App\Models\BusStop;
use App\Models\BusTrip;
use App\Models\CbtAttempt;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\ChatPost;
use App\Models\ClassArm;
use App\Models\ClassBookList;
use App\Models\Concerns\BelongsToSchool;
use App\Models\Department;
use App\Models\Enquiry;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeeItem;
use App\Models\GradingScale;
use App\Models\Guardian;
use App\Models\HandoverTicket;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryRequest;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\ItemVariant;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeItem;
use App\Models\LeaveRequest;
use App\Models\LessonNote;
use App\Models\MessageOptOut;
use App\Models\Payment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PlatformInvoice;
use App\Models\ReportBatch;
use App\Models\ResultPublication;
use App\Models\ResultSummary;
use App\Models\SafeguardingFlag;
use App\Models\SchemeOfWork;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\SiteVisit;
use App\Models\Staff;
use App\Models\StaffLoan;
use App\Models\StaffQuery;
use App\Models\StockCount;
use App\Models\StockDelivery;
use App\Models\StoreOrder;
use App\Models\Student;
use App\Models\StudyAnswer;
use App\Models\StudyChat;
use App\Models\Subject;
use App\Models\Supplier;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\UnansweredQuestion;
use App\Models\User;
use App\Services\Messaging\ParentChat;
use App\Services\People\StudentRegistrar;
use App\Services\StandardStructure;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * PRD security rule: automated tests for every model and endpoint proving
 * school A cannot read or change school B's data. New tenant models and
 * routes are picked up automatically; a route parameter without a mapping
 * below fails the test until one is added.
 */
class IsolationSweepTest extends TestCase
{
    use RefreshDatabase;

    /** Route parameter name => how to find a school B record for it. */
    private function parameterResolvers(): array
    {
        return [
            'user' => fn () => User::first(),
            'student' => fn () => Student::first(),
            'campus' => fn () => app(CurrentSchool::class)->get()->slug, // another school, by its slug
            'guardian' => fn () => Guardian::first(),
            'chat' => fn () => StudyChat::first(),
            'flag' => fn () => SafeguardingFlag::first(),
            'studyAnswer' => fn () => StudyAnswer::first(),
            'staff' => fn () => Staff::first(),
            'term' => fn () => Term::first(),
            'section' => fn () => Section::first(),
            'scale' => fn () => GradingScale::first(),
            'class' => fn () => SchoolClass::first(),
            'arm' => fn () => ClassArm::first(),
            'subject' => fn () => Subject::first(),
            'batch' => fn () => ReportBatch::first(),
            'assignment' => fn () => Assignment::first(),
            'leave' => fn () => LeaveRequest::first(),
            'note' => fn () => LessonNote::first(),
            'optOut' => fn () => MessageOptOut::first(),
            'department' => fn () => Department::first(),
            'invoice' => fn () => Invoice::first(),
            'payment' => fn () => Payment::first(),
            'item' => fn () => FeeItem::first(),
            'code' => fn () => ResultSummary::first()?->verify_code,
            'ticket' => fn () => SupportTicket::first(),
            'message' => fn () => (string) SupportMessage::first()?->id,
            'visit' => fn () => SiteVisit::first(),
            'conversation' => fn () => AiConversation::first(),
            'aiMessage' => fn () => (string) AiMessage::where('status', 'pending_approval')->first()?->id,
            'handover' => fn () => HandoverTicket::first(),
            'knowledgeItem' => fn () => KnowledgeItem::first(),
            'document' => fn () => KnowledgeDocument::first(),
            'gap' => fn () => (string) UnansweredQuestion::first()?->id,
            'storeOrder' => fn () => StoreOrder::first(),
            'inventoryItem' => fn () => InventoryItem::first(),
            'itemVariant' => fn () => ItemVariant::first(),
            'stockDelivery' => fn () => StockDelivery::first(),
            'supplier' => fn () => Supplier::first(),
            'busRoute' => fn () => BusRoute::first(),
            'busStop' => fn () => BusStop::first(),
            'busAssignment' => fn () => (string) BusAssignment::first()?->id,
            'bus' => fn () => Bus::first(),
            'busTrip' => fn () => BusTrip::first(),
            'scheme' => fn () => SchemeOfWork::first(),
            'run' => fn () => PayrollRun::first(),
            'expense' => fn () => Expense::first(),
            'role' => fn () => \Spatie\Permission\Models\Role::where('is_custom', true)->first()?->name,
            'payslip' => fn () => Payslip::first(),
            'loan' => fn () => StaffLoan::first(),
            'appraisal' => fn () => Appraisal::first(),
            'query' => fn () => StaffQuery::first(),
            'application' => fn () => Application::first(),
            'question' => fn () => CbtQuestion::first(),
            'test' => fn () => CbtTest::first(),
            'thread' => fn () => app(ParentChat::class)->general(),
            'post' => fn () => ChatPost::first() ?? app(ParentChat::class)->general()->posts()->create(['author' => 'staff', 'body' => 'Hi']),
            'enquiry' => fn () => Enquiry::first() ?? Enquiry::create(['parent_name' => 'B', 'phone' => '+2348030000009', 'source' => 'walk_in', 'stage' => 'new']),
            'attempt' => fn () => CbtAttempt::first() ?? CbtTest::first()->attempts()->create(['student_id' => Student::first()->id, 'pin' => '111111']),
            'pair' => fn () => CbtTest::first()->school_class_id.'|'.CbtTest::first()->subject_id,
            'stockCount' => fn () => StockCount::first(),
            'inventoryRequest' => fn () => InventoryRequest::first(),
            'bookList' => fn () => (string) ClassBookList::first()?->id,
            'platformInvoice' => fn () => PlatformInvoice::where('school_id', app(CurrentSchool::class)->id())->first()?->ulid,
        ];
    }

    /** Parameters that are not records (e.g. an import type). */
    private const LITERAL_PARAMETERS = ['type' => 'students', 'token' => 'x', 'key' => 'absence', 'tour' => 'proprietor-dashboard', 'lang' => 'en', 'index' => 0];

    /** Seed school B with one of everything. */
    private function populate(School $school): void
    {
        $this->inSchool($school, function () {
            app(StandardStructure::class)->apply(['jss'], ['A'], 2026);
            $teacher = Staff::create(['staff_no' => 'T1', 'first_name' => 'Teacher', 'last_name' => 'Bee', 'email' => 't@b.test']);
            $teacher->user()->associate(User::factory()->create())->save();

            // A published result with a verify code, and a finished report batch.
            $term = Term::current();
            $arm = ClassArm::first();
            $student = Student::create(['admission_no' => 'B1', 'first_name' => 'Bee', 'last_name' => 'Student', 'gender' => 'male']);
            $student->enrollIn($arm, $term->academicSession);
            $chat = StudyChat::create(['student_id' => $student->id, 'last_message_at' => now()]);
            $said = $chat->messages()->create(['role' => 'student', 'body' => 'B private chat']);
            SafeguardingFlag::create(['student_id' => $student->id, 'study_message_id' => $said->id, 'severity' => 'concern', 'category' => 'bullying']);
            StudyAnswer::create(['level' => 'JSS 1', 'question_key' => 'b school', 'question' => 'B question', 'answer' => 'B answer']);
            ResultSummary::create(['term_id' => $term->id, 'class_arm_id' => $arm->id, 'student_id' => $student->id, 'total' => 50, 'average' => 50, 'subjects_count' => 1, 'position' => 1, 'out_of' => 1, 'verify_code' => 'BSCHOOLCODE']);
            ResultPublication::for($term, $arm)->update(['status' => 'published']);
            // Fees: an item, an invoice and a payment with evidence.
            $item = FeeItem::create(['name' => 'Tuition', 'category' => 'tuition']);
            $invoice = Invoice::create(['student_id' => $student->id, 'term_id' => $term->id, 'number' => 'INV/B/1', 'status' => 'open']);
            InvoiceLine::create(['invoice_id' => $invoice->id, 'fee_item_id' => $item->id, 'description' => 'Tuition', 'amount_kobo' => 1000]);
            Payment::create(['student_id' => $student->id, 'amount_kobo' => 1000, 'method' => 'cash', 'status' => 'pending_approval', 'reference' => 'B-REF', 'evidence_path' => 'x.jpg']);
            // Milestone 5: an assignment, leave, a lesson note and an opt-out.
            Assignment::create(['class_arm_id' => $arm->id, 'subject_id' => $arm->schoolClass->subjects->first()->id, 'title' => 'B work', 'attachment_path' => 'x.pdf', 'attachment_name' => 'x.pdf']);
            LeaveRequest::create(['staff_id' => $teacher->id, 'type' => 'sick', 'starts_on' => today(), 'ends_on' => today()]);
            LessonNote::create(['staff_id' => $teacher->id, 'school_class_id' => $arm->school_class_id, 'subject_id' => $arm->schoolClass->subjects->first()->id, 'week_starting' => today(), 'topic' => 'B', 'content' => 'B']);
            // Milestone 10: payroll and appraisals.
            $q = CbtQuestion::create(['subject_id' => $arm->schoolClass->subjects->first()->id, 'school_class_id' => $arm->school_class_id, 'body' => 'B', 'options' => ['a', 'b'], 'answer' => 0]);
            CbtTest::create(['term_id' => Term::current()->id, 'subject_id' => $q->subject_id, 'school_class_id' => $arm->school_class_id, 'arm_ids' => [$arm->id], 'title' => 'B',
                'duration_minutes' => 5, 'opens_at' => now(), 'closes_at' => now()->addHour(), 'question_ids' => [$q->id], 'question_count' => 1, 'status' => 'published']);
            Application::create(['number' => 'APP/B/1', 'first_name' => 'B', 'last_name' => 'B', 'gender' => 'male', 'date_of_birth' => '2015-01-01',
                'school_class_id' => $arm->school_class_id, 'parent_name' => 'B', 'parent_phone' => '+2348030000009', 'consent_at' => now(),
                'status' => 'offered', 'offer_class_arm_id' => $arm->id, 'documents' => [['path' => 'x.pdf', 'name' => 'x.pdf']]]);
            $run = PayrollRun::create(['month' => '2026-10-01', 'status' => 'approved']);
            \Spatie\Permission\Models\Role::create(['name' => 'custom_b_only', 'guard_name' => 'web', 'school_id' => app(CurrentSchool::class)->id()])->forceFill(['label' => 'B only', 'is_custom' => true])->save();
            Expense::create(['expense_category_id' => ExpenseCategory::create(['name' => 'B costs'])->id, 'spent_on' => today(), 'amount_kobo' => 100, 'payee' => 'B', 'method' => 'cash', 'receipt_path' => 'x.pdf']);
            Payslip::create(['payroll_run_id' => $run->id, 'staff_id' => $teacher->id, 'basic_kobo' => 1, 'gross_kobo' => 1, 'deductions_kobo' => 0, 'net_kobo' => 1]);
            StaffLoan::create(['staff_id' => $teacher->id, 'amount_kobo' => 100, 'monthly_kobo' => 10, 'balance_kobo' => 100]);
            Appraisal::create(['staff_id' => $teacher->id, 'term_id' => Term::current()->id]);
            StaffQuery::create(['staff_id' => $teacher->id, 'kind' => 'query', 'subject' => 'B', 'details' => 'B']);
            SchemeOfWork::create(['term_id' => Term::current()->id, 'staff_id' => $teacher->id, 'school_class_id' => $arm->school_class_id, 'subject_id' => $arm->schoolClass->subjects->first()->id]);
            MessageOptOut::create(['phone' => '+2348030000001']);
            // Milestone 6: a support ticket with a message, a visit and a FigureEdu invoice.
            $ticket = SupportTicket::create(['subject' => 'B help', 'category' => 'other']);
            $msg = new SupportMessage(['body' => 'B', 'attachment_path' => 'x.png', 'attachment_name' => 'x.png']);
            $msg->support_ticket_id = $ticket->id;
            $msg->save();
            SiteVisit::create(['visited_on' => today(), 'visitor' => 'Figuraid', 'work_done' => 'Training']);
            PlatformInvoice::create(['school_id' => app(CurrentSchool::class)->id(), 'number' => 'FE/B/1', 'period' => 'B term', 'student_count' => 1, 'price_per_student_kobo' => 1, 'amount_kobo' => 1, 'due_on' => today()]);
            // Milestone 7: a conversation with a held reply and a handover, knowledge and a gap.
            $conversation = AiConversation::create(['phone' => '+2348030000002', 'channel' => 'whatsapp', 'last_message_at' => now()]);
            AiMessage::create(['ai_conversation_id' => $conversation->id, 'role' => 'assistant', 'channel' => 'whatsapp', 'body' => 'B', 'status' => 'pending_approval']);
            HandoverTicket::create(['ai_conversation_id' => $conversation->id, 'category' => 'other', 'reason' => 'rule', 'summary' => 'B', 'assigned_role' => 'admin_officer']);
            KnowledgeItem::create(['category' => 'faq', 'title' => 'B', 'body' => 'B', 'status' => 'published']);
            KnowledgeDocument::create(['title' => 'B', 'path' => 'x.txt', 'original_name' => 'x.txt']);
            UnansweredQuestion::create(['question' => 'B?']);
            // Milestone 8: catalogue, a delivery, a stocktake, a book list, an order and a request.
            $keeper = User::factory()->create();
            $category = InventoryCategory::create(['name' => 'Books B']);
            $item = InventoryItem::create(['inventory_category_id' => $category->id, 'name' => 'B book']);
            $variant = $item->variants()->create(['label' => 'Standard', 'price_kobo' => 100]);
            StockDelivery::create(['supplier_id' => Supplier::create(['name' => 'B Supplies'])->id, 'received_on' => today(), 'received_by' => $keeper->id]);
            StockCount::create(['started_by' => $keeper->id]);
            ClassBookList::create(['term_id' => $term->id, 'school_class_id' => $arm->school_class_id, 'inventory_item_id' => $item->id]);
            $order = StoreOrder::create(['number' => 'ORD/B/1', 'status' => 'paid', 'payment_method' => 'cash', 'total_kobo' => 100, 'pickup_code' => 'BBBBBBBB', 'paid_at' => now()]);
            InventoryRequest::create(['kind' => 'price', 'item_variant_id' => $variant->id, 'store_order_id' => $order->id, 'payload' => [], 'requested_by' => $keeper->id]);
            ReportBatch::create(['term_id' => $term->id, 'class_arm_id' => $arm->id, 'status' => 'done', 'path' => 'x.pdf', 'count' => 1]);
            // Milestone 9: a route, stop, rider, bus and trip.
            $busRoute = BusRoute::create(['name' => 'B route']);
            $busStop = $busRoute->stops()->create(['name' => 'B stop', 'latitude' => 9, 'longitude' => 7]);
            BusAssignment::create(['student_id' => $student->id, 'bus_route_id' => $busRoute->id, 'bus_stop_id' => $busStop->id]);
            $bus = Bus::create(['name' => 'B bus', 'bus_route_id' => $busRoute->id]);
            BusTrip::create(['bus_id' => $bus->id, 'bus_route_id' => $busRoute->id, 'kind' => 'morning', 'status' => 'running', 'started_by' => $keeper->id, 'started_at' => now()]);
            $arm = ClassArm::first();
            $arm->update(['class_teacher_id' => $teacher->id]);
            TeacherAssignment::create(['staff_id' => $teacher->id, 'subject_id' => $arm->schoolClass->subjects->first()->id, 'class_arm_id' => $arm->id]);
            app(StudentRegistrar::class)->register(
                ['first_name' => 'Bee', 'last_name' => 'Student', 'gender' => 'female'],
                $arm,
                [['name' => 'Bee Parent', 'phone' => '08030000000']],
            );
        });
    }

    /** @return list<class-string<Model>> */
    private function tenantModels(): array
    {
        return collect(File::allFiles(app_path('Models')))
            ->map(fn ($f) => 'App\\Models\\'.str_replace(['/', '.php'], ['\\', ''], $f->getRelativePathname()))
            ->filter(fn ($c) => class_exists($c) && in_array(BelongsToSchool::class, class_uses_recursive($c), true))
            ->values()
            ->all();
    }

    public function test_every_tenant_model_is_invisible_across_schools(): void
    {
        $schoolA = $this->createSchool();
        $schoolB = $this->createSchool();
        $this->populate($schoolB);

        $models = $this->tenantModels();
        $this->assertGreaterThanOrEqual(15, count($models));

        foreach ($models as $class) {
            $idsInB = $this->inSchool($schoolB, fn () => $class::query()->pluck((new $class)->getKeyName()));

            $this->inSchool($schoolA, function () use ($class, $idsInB) {
                $this->assertSame(0, $class::query()->whereIn((new $class)->getKeyName(), $idsInB)->count(), "{$class} leaks across schools");
                foreach ($idsInB as $id) {
                    $this->assertNull($class::find($id), "{$class} #{$id} found from another school");
                }
            });
        }
    }

    public function test_every_school_route_with_a_record_returns_404_for_another_schools_record(): void
    {
        // Hundreds of requests from one user: rate limits would answer 429 before the school check runs.
        $this->withoutMiddleware(ThrottleRequests::class);
        // Every module on, so a module gate cannot hide a missing school check.
        $schoolA = $this->createSchool(['plan' => 'complete']);
        $schoolB = $this->createSchool(['plan' => 'complete']);
        // Add-ons too.
        $schoolA->modules()->updateOrCreate(['module' => 'bus_tracking'], ['enabled' => true]);
        $this->populate($schoolB);
        $proprietorA = $this->schoolUser($schoolA, 'proprietor');

        $resolvers = $this->parameterResolvers();
        $bRecords = [];
        $checked = 0;

        foreach (app('router')->getRoutes() as $route) {
            /** @var Route $route */
            if ($route->getDomain() || ! in_array('tenant', $route->gatherMiddleware(), true)) {
                continue;
            }

            $params = $route->parameterNames();
            $recordParams = array_diff($params, array_keys(self::LITERAL_PARAMETERS));

            if (! $recordParams) {
                continue;
            }

            $values = [];
            foreach ($params as $name) {
                if (isset(self::LITERAL_PARAMETERS[$name])) {
                    $values[$name] = self::LITERAL_PARAMETERS[$name];

                    continue;
                }
                $this->assertArrayHasKey($name, $resolvers, "Add a resolver for route parameter {{$name}} ({$route->uri()}) to the isolation sweep.");
                $bRecords[$name] ??= $this->inSchool($schoolB, $resolvers[$name]);
                $this->assertNotNull($bRecords[$name], "School B has no record for {{$name}}");
                $values[$name] = is_string($bRecords[$name]) ? $bRecords[$name] : $bRecords[$name]->getRouteKey();
            }

            $uri = '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $values[$m[1]], $route->uri()), '/');

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->onSchool($schoolA)->actingAs($proprietorA);
                $response = $this->call($method, $uri);
                $this->assertSame(404, $response->getStatusCode(), "{$method} {$uri} did not return 404 for another school's record");
                $checked++;
            }
        }

        $this->assertGreaterThan(20, $checked);
    }
}
