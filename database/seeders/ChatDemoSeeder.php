<?php

namespace Database\Seeders;

use App\Models\ClassArm;
use App\Models\Guardian;
use App\Models\User;
use App\Services\Messaging\ParentChat;
use Illuminate\Database\Seeder;

/** School-wide news, a class channel and a few private family threads, so the inbox has life in it. */
class ChatDemoSeeder extends Seeder
{
    public function run(): void
    {
        $chat = app(ParentChat::class);
        $principal = User::where('email', 'principal@demo.test')->first() ?? User::first();
        $admin = User::where('email', 'admin@demo.test')->first() ?? $principal;

        $say = function ($thread, ?User $user, string $author, string $body, int $minutesAgo) {
            $post = $thread->posts()->create(['user_id' => $user?->id, 'author' => $author, 'body' => $body]);
            $at = now()->subMinutes($minutesAgo);
            $post->forceFill(['created_at' => $at, 'updated_at' => $at, 'nudged_at' => $author === 'staff' ? $at : null])->save();
            $thread->update(['last_post_at' => $at]);
        };

        $general = $chat->general();
        $say($general, $principal, 'staff', 'Good morning parents! Mid-term break runs from Thursday to Monday. School resumes Tuesday at 7:45am.', 60 * 50);
        $say($general, $principal, 'staff', "Our Inter-house Sports Day holds on Saturday from 9am. Parents are welcome — wear your child's house colour!", 60 * 26);
        $say($general, $admin, 'staff', 'Reminder: second-term fees are due by Friday. You can pay online from the Fees tab in this app.', 60 * 3);

        $arm = ClassArm::with('schoolClass')->whereHas('schoolClass', fn ($q) => $q->where('name', 'JSS 1'))->first() ?? ClassArm::first();
        if ($arm) {
            $teacher = User::where('email', 'obinna.eze@demo.test')->first() ?? $principal;
            $class = $chat->forArm($arm);
            $say($class, $teacher, 'staff', 'JSS 1 parents: our maths test on fractions is on Wednesday. The practice quiz is open in the CBT app.', 60 * 20);
            $say($class, $teacher, 'staff', 'Please sign and return the excursion forms by Thursday.', 60 * 5);
        }

        $guardians = Guardian::whereHas('students', fn ($q) => $q->where('status', 'active'))->orderBy('id')->take(4)->get();
        $scripts = [
            [['staff', $admin, 'Good afternoon. Chidi was not feeling well after break, so he is resting in the sick bay. Nothing serious.', 180],
                ['parent', null, 'Thank you for letting me know. I will pick him up at 2pm.', 170],
                ['staff', $admin, "No problem. He'll be ready at the gate.", 165]],
            [['parent', null, 'Good morning. Please, when is the PTA meeting this term?', 900],
                ['staff', $principal, 'Good morning! It is on the 14th at 10am in the school hall.', 860]],
            [['staff', $principal, 'Congratulations — your daughter came first in the spelling bee today! 🎉', 45]],
            [['parent', null, 'Hello, I paid part of the fees yesterday. Can you confirm it?', 25]],
        ];
        foreach ($guardians as $i => $g) {
            $thread = $chat->forFamily($g);
            foreach ($scripts[$i] ?? [] as [$author, $user, $body, $ago]) {
                $say($thread, $author === 'parent' ? ($g->user ?? null) : $user, $author, $body, $ago);
            }
        }
    }
}
