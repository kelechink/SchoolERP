<?php

namespace App\Services\Study;

use App\Models\StudyAnswer;
use Illuminate\Support\Str;

/**
 * Answers that cost no AI tokens: greetings and questions about the helper
 * itself come from built-in text, and common opening questions reuse an
 * earlier answer given to a pupil at the same class level.
 */
class QuickAnswers
{
    public const KEEP_DAYS = 180;

    private const STOP_WORDS = ['a', 'an', 'the', 'is', 'are', 'was', 'were', 'be', 'what', 'whats', 'how', 'why', 'please', 'pls', 'plz',
        'explain', 'me', 'tell', 'can', 'could', 'you', 'u', 'i', 'to', 'of', 'in', 'on', 'for', 'and', 'do', 'does', 'did', 'about',
        'define', 'definition', 'meaning', 'mean', 'means', 'give', 'help', 'with', 'my', 'it', 'this', 'that', 'by', 'abeg', 'sir', 'maam', 'ma'];

    /** @param array{daily_limit: int, from_hour: int, to_hour: int, parents_can_read: bool} $settings */
    public function builtIn(string $text, array $settings, int $left): ?string
    {
        $t = Str::of($text)->lower()->replaceMatches('/[^a-z0-9\s]/', ' ')->squish()->toString();

        return match (true) {
            (bool) preg_match('/^(hi+|hello+|hey+|good (morning|afternoon|evening|day)|how far|howdy)( there| helper| sir| ma)?$/', $t) => "Hello! I'm your study helper. Ask me about any school subject, for example \"How do I add fractions?\" or \"What is photosynthesis?\", and we'll work through it together.",
            (bool) preg_match('/^(thank(s| you)( so much| very much)?|ok(ay)?( thanks?)?|bye|goodbye|see you)$/', $t) => "You're welcome! Keep practising, and come back any time you have a question.",
            (bool) preg_match('/\b(who|what) are you\b|\bwhat can you do\b|\bare you (a )?(human|real|person|robot|ai)\b/', $t) => "I'm an AI study helper, not a person. I can explain topics, give you practice questions and check your working in any school subject. I won't just hand over homework answers: I'll help you get there yourself.",
            (bool) preg_match('/\bwho (can|will) (see|read)\b|\b(see|read) (my|our) chats?\b|\bis (this|it) private\b/', $t) => 'Your teachers can read these chats'.($settings['parents_can_read'] ? ', and so can your parents' : '').'. That helps keep everyone safe. Please never share your phone number, address or passwords here.',
            (bool) preg_match('/\bhow many (questions|more)\b|\bquestions (left|remaining)\b/', $t) => "You have {$left} question".($left === 1 ? '' : 's')." left today (out of {$settings['daily_limit']}).",
            (bool) preg_match('/\b(when|what time) (do|does|will) (you|the helper|it) (open|close|start|stop)\b|\bopening hours\b/', $t) => "I'm open from {$settings['from_hour']}:00 to {$settings['to_hour']}:00 every day.",
            default => null,
        };
    }

    /** A spelling- and order-insensitive key for a question, or null if it is too short to reuse safely. */
    public function key(string $text): ?string
    {
        $words = Str::of($text)->lower()->replaceMatches('/[^a-z0-9\s]/', ' ')->squish()->explode(' ')
            ->map(fn ($w) => strlen($w) > 3 ? rtrim($w, 's') : $w)
            ->reject(fn ($w) => $w === '' || in_array($w, self::STOP_WORDS, true))->unique()->sort()->values();

        return $words->isNotEmpty() && $words->count() <= 12 && strlen($words->join('')) >= 4 ? Str::limit($words->join(' '), 190, '') : null;
    }

    public function find(string $level, string $text): ?StudyAnswer
    {
        $key = $this->key($text);

        return $key === null ? null : StudyAnswer::where('level', $level)->where('question_key', $key)
            ->where('updated_at', '>=', now()->subDays(self::KEEP_DAYS))->first();
    }

    public function remember(string $level, string $question, string $answer): void
    {
        if ($key = $this->key($question)) {
            StudyAnswer::updateOrCreate(['level' => $level, 'question_key' => $key], ['question' => mb_substr($question, 0, 600), 'answer' => $answer]);
        }
    }
}
