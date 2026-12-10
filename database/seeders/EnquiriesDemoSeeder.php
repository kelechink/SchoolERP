<?php

namespace Database\Seeders;

use App\Models\Enquiry;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Enquiries at every stage, so the board and the conversion numbers have something to show. */
class EnquiriesDemoSeeder extends Seeder
{
    public function run(): void
    {
        $classes = SchoolClass::orderBy('level')->pluck('id', 'name');
        $officer = User::whereHas('roles', fn ($q) => $q->where('name', 'admin_officer'))->first() ?? User::first();
        $rows = [
            // parent, phone, child, class, source, stage, days ago, follow-ups, note
            ['Mrs. Ngozi Eze', '08031230001', 'Chisom', 'Nursery 1', 'walk_in', 'new', 0, 0, 'Walked in at closing time; wants a tour on Saturday.'],
            ['Mr. Bello Musa', '08031230002', 'Aisha', 'Primary 1', 'website', 'new', 1, 1, null],
            ['Mrs. Funmi Adeyemi', '08031230003', 'Tolu', 'JSS 1', 'referral', 'contacted', 4, 2, 'Referred by the Okafor family (Primary 4).'],
            ['Dr. Emeka Obi', '08031230004', 'Kene', 'SSS 1', 'phone', 'contacted', 9, 3, 'Asked about science labs and WAEC results.'],
            ['Mrs. Halima Sani', '08031230005', 'Zainab', 'Primary 3', 'social', 'contacted', 16, 4, 'Saw our Instagram post about the reading club.'],
            ['Mr. Tunde Bakare', '08031230006', 'Ife', 'JSS 2', 'event', 'visited', 6, 2, 'Came to the open day with his wife. Liked the ICT room.'],
            ['Mrs. Grace Okon', '08031230007', 'Ekemini', 'Primary 5', 'walk_in', 'visited', 12, 3, 'Visited; comparing with two other schools. Fees are the concern.'],
            ['Mr. Yusuf Ibrahim', '08031230008', 'Fatima', 'Nursery 2', 'website', 'applied', 20, 3, null],
            ['Mrs. Amaka Nwosu', '08031230009', 'Obinna', 'JSS 1', 'referral', 'enrolled', 35, 4, null],
            ['Mr. Segun Alade', '08031230010', 'Bisi', 'Primary 2', 'phone', 'enrolled', 50, 3, null],
            ['Mrs. Rita Uche', '08031230011', 'Daniel', 'SSS 2', 'social', 'lost', 40, 5, null],
            ['Mr. Paul Etim', '08031230012', 'Grace', 'Primary 4', 'walk_in', 'enrolled', 22, 2, null],
            ['Mrs. Kemi Lawal', '08031230013', 'Seyi', 'JSS 1', 'website', 'contacted', 2, 1, null],
            ['Alhaji Musa Garba', '08031230014', 'Usman', 'Primary 6', 'phone', 'new', 0, 0, 'Two children; asked about sibling discount.'],
        ];
        $sequence = config('figureedu.school_settings.enquiries.sequence');
        foreach ($rows as [$parent, $phone, $child, $class, $source, $stage, $ago, $sent, $note]) {
            $created = now()->subDays($ago)->setTime(9 + $ago % 7, 15);
            $open = in_array($stage, Enquiry::OPEN, true) && $stage !== 'applied';
            $next = $open ? (isset($sequence[$sent]) ? $created->copy()->addDays($sequence[$sent][0]) : now()->addDays(30 - $ago % 30)) : null;
            $e = Enquiry::create([
                'parent_name' => $parent, 'phone' => '+234'.substr($phone, 1), 'child_name' => $child, 'school_class_id' => $classes[$class] ?? null,
                'source' => $source, 'stage' => $stage, 'notes' => $note, 'follow_ups_sent' => $sent, 'auto_follow_up' => true,
                'next_follow_up_at' => $next?->max(now()->subHours(2)), 'last_contacted_at' => $sent ? $created->copy()->addDays(min($ago, 3)) : null,
                'lost_reason' => $stage === 'lost' ? 'Chose a school closer to home' : null,
                'converted_at' => $stage === 'enrolled' ? $created->copy()->addDays(min($ago, 18)) : null,
                'assigned_to' => $ago % 2 ? $officer?->id : null, 'created_by' => $officer?->id,
            ]);
            $e->forceFill(['created_at' => $created, 'updated_at' => $created->copy()->addDays(min($ago, 5))])->save();
            $e->activities()->create(['kind' => 'note', 'body' => 'Enquiry recorded ('.Enquiry::SOURCES[$source].').', 'user_id' => $officer?->id])
                ->forceFill(['created_at' => $created])->save();
            for ($i = 0; $i < $sent; $i++) {
                $key = $sequence[$i][1] ?? 'enquiry_checkin';
                $e->activities()->create(['kind' => 'message', 'body' => 'Automatic follow-up sent: '.config('figureedu.message_templates.'.$key.'.name').'.'])
                    ->forceFill(['created_at' => $created->copy()->addDays($sequence[$i][0] ?? 30)])->save();
            }
            if ($stage === 'visited') {
                $e->activities()->create(['kind' => 'visit', 'body' => 'Visited the school and met the head teacher.', 'user_id' => $officer?->id]);
            }
        }
    }
}
