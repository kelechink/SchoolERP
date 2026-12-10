<?php

namespace App\Support;

use App\Models\ProductTour;
use App\Models\User;
use App\Models\UserTourProgress;
use Illuminate\Support\Collection;

/**
 * Guided tours (Driver.js). Steps live in product_tours so Figuraid can
 * edit them, in English and Pidgin, without a release; DEFAULTS seeds them.
 * A tour starts by itself the first time a user with one of its roles
 * opens its page, and again when its version is raised.
 */
class Tours
{
    private const STAFF = ['proprietor', 'principal', 'bursar', 'finance_manager', 'accountant', 'cashier', 'admin_officer', 'class_teacher', 'subject_teacher', 'storekeeper', 'bus_crew'];

    public const DEFAULTS = [
        'proprietor-dashboard' => [
            'title' => 'Your dashboard', 'roles' => ['proprietor', 'principal'], 'route' => 'dashboard',
            'steps' => [
                ['title' => 'Welcome to FigureEdu', 'text' => ['en' => 'A quick look around. You can replay this tour from the ? menu at any time.', 'pcm' => 'Make we show you around small. You fit replay am from the ? menu anytime.']],
                ['element' => '[data-tour=getting-started]', 'title' => 'Getting started', 'text' => ['en' => 'Work through this list to go live: classes, staff, students, fees and invoices.', 'pcm' => 'Follow this list make school ready: classes, staff, students, fees and invoice.']],
                ['element' => '[data-tour=dashboard-figures]', 'title' => 'Today at a glance', 'text' => ['en' => 'Fees collected against what is expected, payments today, attendance and student numbers.', 'pcm' => 'Money wey don enter versus wetin suppose enter, payment of today, attendance and number of students.']],
                ['element' => '[data-tour=main-nav]', 'title' => 'Everything else', 'text' => ['en' => 'Students, staff, results, fees and messages are all up here.', 'pcm' => 'Students, staff, result, fees and messages dey for up here.']],
                ['element' => '[data-tour=help-menu]', 'title' => 'Help is here', 'text' => ['en' => 'Tours, and a direct line to Figuraid support, any time of day.', 'pcm' => 'Tours, and straight line to Figuraid support, any time.']],
            ],
        ],
        'staff-dashboard' => [
            'title' => 'Your day', 'roles' => ['class_teacher', 'subject_teacher', 'bursar', 'finance_manager', 'accountant', 'cashier', 'admin_officer', 'storekeeper'], 'route' => 'dashboard',
            'steps' => [
                ['element' => '[data-tour=clock-in]', 'title' => 'Clock in', 'text' => ['en' => 'Clock in when you arrive and out when you leave. After 15 minutes past start time it counts as late.', 'pcm' => 'Clock in when you reach and clock out when you dey go. If you pass 15 minutes after resumption, e go show late.']],
                ['element' => '[data-tour=my-work]', 'title' => 'Your work', 'text' => ['en' => 'Assignments, lesson notes and leave requests are here.', 'pcm' => 'Assignment, lesson note and leave request dey here.']],
                ['element' => '[data-tour=main-nav]', 'title' => 'Menu', 'text' => ['en' => 'You only see what your role allows.', 'pcm' => 'Na only wetin your role allow you go see.']],
            ],
        ],
        'bursar-fees' => [
            'title' => 'Fees and invoices', 'roles' => ['proprietor', 'bursar', 'finance_manager', 'accountant', 'cashier'], 'route' => 'fees.invoices',
            'steps' => [
                ['element' => '[data-tour=generate-invoices]', 'title' => 'Raise invoices', 'text' => ['en' => 'Once the fee structure is set, raise every student\'s invoice for the term in one go. Old balances are carried forward.', 'pcm' => 'When fee structure don set, raise invoice for all students one time. Old debt go carry follow.']],
                ['element' => '[data-tour=invoice-list]', 'title' => 'Invoices', 'text' => ['en' => 'Open an invoice for the PDF, instalments and the parent\'s pay link.', 'pcm' => 'Open invoice to see PDF, instalment and pay link for parent.']],
                ['element' => '[data-tour=main-nav]', 'title' => 'Payments and debtors', 'text' => ['en' => 'Record cash and transfers under Payments; the debtors list is one click away.', 'pcm' => 'Record cash and transfer for Payments; debtors list dey near.']],
            ],
        ],
        'teacher-grid' => [
            'title' => 'Entering scores', 'roles' => ['class_teacher', 'subject_teacher'], 'route' => 'results.grid',
            'steps' => [
                ['element' => '[data-tour=score-grid]', 'title' => 'The score grid', 'text' => ['en' => 'Type a score and move on: every change saves by itself.', 'pcm' => 'Type score and continue: everything dey save by itself.']],
                ['element' => '[data-tour=sync-badge]', 'title' => 'Working offline', 'text' => ['en' => 'If the network drops, scores are kept on this phone and sent when it comes back. This shows how many are waiting.', 'pcm' => 'If network go, the scores go stay for this phone and send when network return. This one show how many dey wait.']],
            ],
        ],
        'teacher-register' => [
            'title' => 'Taking the register', 'roles' => ['class_teacher'], 'route' => 'attendance.show',
            'steps' => [
                ['element' => '[data-tour=mark-all]', 'title' => 'Quick start', 'text' => ['en' => 'Mark everyone present, then change the few who are absent or late.', 'pcm' => 'Mark everybody present first, then change the few wey no come or come late.']],
                ['element' => '[data-tour=save-register]', 'title' => 'Save', 'text' => ['en' => 'Parents of absent children get a WhatsApp or SMS. Offline? It sends when you reconnect.', 'pcm' => 'Parents of pikin wey no come go get WhatsApp or SMS. No network? E go send when network come.']],
            ],
        ],
        'parent-portal' => [
            'title' => 'The parent portal', 'roles' => ['parent'], 'route' => 'portal.home',
            'steps' => [
                ['element' => '[data-tour=child-card]', 'title' => 'Your child', 'text' => ['en' => 'Tap a child for fees and the pay link, receipts, results and attendance.', 'pcm' => 'Touch your pikin name to see fees, pay link, receipt, result and attendance.']],
                ['element' => '[data-tour=help-menu]', 'title' => 'Messages from the school', 'text' => ['en' => 'The school sends receipts, absence alerts and results notices by WhatsApp or SMS. Reply STOP to stop them.', 'pcm' => 'School dey send receipt, absence alert and result notice for WhatsApp or SMS. Reply STOP if you no want am again.']],
            ],
        ],
    ];

    /** Create or refresh the default tours (raising the version when steps change). */
    public static function seedDefaults(): void
    {
        foreach (self::DEFAULTS as $key => $tour) {
            $existing = ProductTour::where('key', $key)->first();
            if (! $existing) {
                ProductTour::create(['key' => $key] + $tour);
            }
        }
    }

    public static function lang(): string
    {
        return request()->cookie('figureedu_lang') === 'pcm' ? 'pcm' : 'en';
    }

    /** @return Collection<int, ProductTour> tours this user may take */
    public function available(User $user): Collection
    {
        $roles = $user->getRoleNames()->all();

        return ProductTour::orderBy('id')->get()->filter(fn (ProductTour $t) => array_intersect($roles, $t->roles))->values();
    }

    /** What the page needs: tours for this route, and which (if any) starts now. */
    public function payload(User $user, ?string $route): array
    {
        $tours = $this->available($user);
        $here = $tours->where('route', $route)->values();
        $progress = UserTourProgress::where('user_id', $user->id)->pluck('version', 'tour_key');
        $requested = request()->query('tour');
        $auto = $here->first(fn ($t) => $t->key === $requested)
            ?? $here->first(fn ($t) => ! isset($progress[$t->key]) || $progress[$t->key] < $t->version);
        $lang = self::lang();

        return [
            'here' => $here->map(fn ($t) => ['key' => $t->key, 'title' => $t->title, 'version' => $t->version, 'steps' => $t->stepsFor($lang)])->all(),
            'autostart' => $auto?->key,
            'progressUrl' => route('tours.progress', ['tour' => '__KEY__']),
            'labels' => $lang === 'pcm' ? ['next' => 'Next', 'prev' => 'Back', 'done' => 'I don finish'] : ['next' => 'Next', 'prev' => 'Back', 'done' => 'Done'],
        ];
    }
}
