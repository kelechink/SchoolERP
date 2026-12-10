<?php

namespace App\Services\Assistant\Llm;

use Illuminate\Support\Str;

/**
 * Built-in answers when no Claude API key is configured: recognises the
 * common parent questions (balance, paying, results, attendance, resumption
 * date), calls the same approved tools the real model would, and words a
 * short reply. Anything else is looked up in the knowledge base.
 */
class OfflineModel implements AssistantModel
{
    private const INTENTS = [
        'pay' => ['pay link', 'pay now', 'how do i pay', 'how i go pay', 'make payment', 'pay fees', 'pay the fees', 'paystack', 'payment link'],
        'balance' => ['balance', 'owe', 'owing', 'outstanding', 'how much', 'school fees', 'fees', 'debt'],
        'results' => ['result', 'report card', 'exam', 'scores', 'grade'],
        'attendance' => ['attendance', 'absent', 'present', 'late', 'school today', 'go school'],
        'calendar' => ['resume', 'resumption', 'reopen', 'term start', 'term begin', 'holiday', 'vacation', 'close', 'calendar', 'when does school'],
        'change' => ['change the', 'change my', 'update the', 'correct the', 'reduce', 'remove the', 'delete', 'increase', 'edit the', 'waive'],
    ];

    public function name(): string
    {
        return 'offline';
    }

    public function write(string $instructions, string $material): ?string
    {
        return null;
    }

    public function research(string $instructions, string $material, int $searches = 5): ?string
    {
        return null;
    }

    public function turn(string $system, array $messages, array $tools): ModelTurn
    {
        $available = array_column($tools, 'name');
        $question = $this->lastQuestion($messages);
        $intent = $this->intent($question);
        $pidgin = $this->isPidgin($question);
        $results = $this->toolResults($messages);

        if ($intent === 'change') {
            return $this->say($pidgin
                ? 'Sorry, I no fit change any school record. If something no correct, reply "talk to staff" and the school go check am.'
                : 'Sorry, I can\'t change any school records. If something looks wrong, reply "talk to staff" and the school will look into it.');
        }

        // Step 1: work out which children we are talking about.
        if (in_array($intent, ['balance', 'pay', 'results', 'attendance'], true) && in_array('get_my_children', $available, true)) {
            if (! isset($results['get_my_children'])) {
                return $this->call([['get_my_children', []]]);
            }
            $children = $results['get_my_children'][0]['children'] ?? [];
            if ($children === []) {
                return $this->say('I could not find any children linked to this number. Please contact the school office.');
            }
            $tool = ['balance' => 'get_balance', 'pay' => 'get_pay_link', 'results' => 'get_result_status', 'attendance' => 'get_attendance'][$intent];
            if (! isset($results[$tool])) {
                return $this->call(array_map(fn ($c) => [$tool, $intent === 'attendance'
                    ? ['student_ref' => $c['student_ref'], 'period' => 'this_week']
                    : ['student_ref' => $c['student_ref']]], $children));
            }

            return $this->say($this->compose($intent, $results[$tool], $pidgin));
        }

        if ($intent === 'calendar' && in_array('get_school_calendar', $available, true)) {
            if (! isset($results['get_school_calendar'])) {
                return $this->call([['get_school_calendar', []]]);
            }

            return $this->say($this->compose('calendar', $results['get_school_calendar'], $pidgin));
        }

        if (! isset($results['search_school_knowledge'])) {
            return $this->call([['search_school_knowledge', ['query' => Str::limit($question, 200, '')]]]);
        }
        $passages = $results['search_school_knowledge'][0]['passages'] ?? [];
        if ($passages === []) {
            return $this->say($pidgin
                ? 'I no get that answer now. I don tell the school about your question. Reply "talk to staff" if you wan talk to person.'
                : 'I don\'t have that information yet, so I have passed your question to the school. Reply "talk to staff" to speak with a person.');
        }

        return $this->say(Str::limit(strip_tags($passages[0]['text']), 600));
    }

    private function compose(string $intent, array $results, bool $pidgin): string
    {
        $lines = [];
        foreach ($results as $r) {
            if (isset($r['error'])) {
                continue;
            }
            $name = $r['student'] ?? 'Your child';
            $lines[] = match ($intent) {
                'balance' => ($r['balance_kobo'] ?? 0) > 0
                    ? "{$name}: {$r['balance']} outstanding".(isset($r['next_instalment']) ? " (next instalment {$r['next_instalment']['amount']} due {$r['next_instalment']['due_on']})" : '').'.'
                    : "{$name}: no balance owing. Thank you!",
                'pay' => isset($r['link']) ? "{$name}: pay {$r['balance']} securely here: {$r['link']}" : "{$name}: {$r['message']}",
                'results' => $r['message'],
                'attendance' => "{$name} this week: {$r['present']} present, {$r['absent']} absent, {$r['late']} late.",
                'calendar' => trim(($r['current_term'] ?? '').'. '.($r['next_term_starts_on'] ? 'Next term starts on '.$r['next_term_starts_on'].'.' : '')),
                default => '',
            };
        }
        $body = implode("\n", array_filter($lines)) ?: 'I could not find that information right now. Please contact the school office.';

        return $pidgin ? 'No wahala! '.$body : $body;
    }

    private function intent(string $text): ?string
    {
        $text = Str::lower($text);
        foreach (self::INTENTS as $intent => $words) {
            foreach ($words as $word) {
                if (str_contains($text, $word)) {
                    return $intent;
                }
            }
        }

        return null;
    }

    private function isPidgin(string $text): bool
    {
        return (bool) preg_match('/\b(abeg|wetin|dey|una|how far|wey|abi|sabi|oya|pikin|wahala|na im)\b/i', $text);
    }

    /** The parent's latest plain-text message. */
    private function lastQuestion(array $messages): string
    {
        foreach (array_reverse($messages) as $m) {
            if ($m['role'] === 'user' && is_string($m['content'])) {
                return $m['content'];
            }
        }

        return '';
    }

    /** Tool results since the parent's latest message, grouped by tool name. */
    private function toolResults(array $messages): array
    {
        $names = [];
        $results = [];
        foreach (array_reverse($messages) as $m) {
            if ($m['role'] === 'user' && is_string($m['content'])) {
                break;
            }
            if ($m['role'] === 'assistant' && is_array($m['content'])) {
                foreach ($m['content'] as $block) {
                    if (is_array($block) && ($block['type'] ?? null) === 'tool_use') {
                        $names[$block['id']] = $block['name'];
                    }
                }
            }
        }
        foreach ($messages as $m) {
            if ($m['role'] === 'user' && is_array($m['content'])) {
                foreach ($m['content'] as $block) {
                    if (($block['type'] ?? null) === 'tool_result' && isset($names[$block['toolUseID']])) {
                        $results[$names[$block['toolUseID']]][] = json_decode($block['content'], true) ?? [];
                    }
                }
            }
        }

        return $results;
    }

    private function call(array $calls): ModelTurn
    {
        $content = [];
        $uses = [];
        foreach ($calls as [$name, $input]) {
            $use = ['id' => 'toolu_offline_'.Str::random(12), 'name' => $name, 'input' => $input];
            $uses[] = $use;
            $content[] = ['type' => 'tool_use'] + $use;
        }

        return new ModelTurn('tool_use', '', $uses, $content, 'offline');
    }

    private function say(string $text): ModelTurn
    {
        return new ModelTurn('end_turn', $text, [], [['type' => 'text', 'text' => $text]], 'offline');
    }
}
