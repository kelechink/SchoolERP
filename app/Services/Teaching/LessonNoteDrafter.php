<?php

namespace App\Services\Teaching;

use App\Models\SchoolClass;
use App\Models\Subject;
use App\Services\Assistant\Llm\AssistantModel;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Drafts a weekly lesson note in the usual Nigerian layout from the class,
 * subject, topic and objectives. The teacher reads and edits the draft
 * before submitting it; nothing is saved here.
 */
class LessonNoteDrafter
{
    public const INSTRUCTIONS = <<<'TXT'
You help a teacher in a Nigerian school write a weekly lesson note on the NERDC curriculum.
- Pitch it at the class given, using Nigerian examples (naira, local foods, places, names) where natural.
- Use these headings in this order, each on its own line followed by a colon: Topic, Sub-topics, Duration, Behavioural objectives, Instructional materials, Previous knowledge, Introduction, Presentation (step by step), Evaluation, Conclusion, Assignment.
- Behavioural objectives start "By the end of the lesson, pupils should be able to:" and are measurable.
- Evaluation has 3 to 5 short questions. Keep it practical for a normal classroom with a whiteboard.
- Plain text only: no markdown symbols, tables or emojis. At most about 700 words.
- If the topic does not belong in this subject or class, still write the note and start with one line: "Note: this topic is usually taught in <class>."
TXT;

    public function __construct(private AssistantModel $model) {}

    public function draft(SchoolClass $class, Subject $subject, string $topic, ?string $objectives, ?int $week = null): string
    {
        $stage = $class->standard_key && $class->standard_key !== $class->name ? " (equivalent to {$class->standard_key})" : '';
        $material = "Class: {$class->name}{$stage}\nSubject: {$subject->name}\n".($week ? "Week of term: {$week}\n" : '')
            ."Topic: {$topic}\n".($objectives ? "The teacher's objectives:\n".Str::limit($objectives, 1500)."\n" : '');

        $reply = $this->model->write(self::INSTRUCTIONS, $material);
        if ($reply === null || trim($reply) === '') {
            throw new RuntimeException($this->model->name() === 'offline'
                ? 'The AI is not set up on this server (no API key), so lesson notes cannot be drafted.'
                : 'The AI did not return a draft. Try again in a minute.');
        }

        // Strip any markdown the model added anyway.
        $text = preg_replace(['/^#{1,6}\s*/m', '/\*\*(.+?)\*\*/s', '/^\s*[*-]\s+/m'], ['', '$1', '- '], trim($reply));

        return Str::limit($text, 19000, '');
    }
}
