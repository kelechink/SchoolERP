<?php

namespace App\Services\Study;

/**
 * A first, local check on what a child types and on what the AI answers,
 * before anything leaves the school or reaches the child. Patterns cover
 * plain English and common Nigerian Pidgin. Words that are normal in
 * lessons ("sexual reproduction", "drug abuse" as a topic) are left alone.
 *
 * Results:
 *   urgent  - possible risk to the child: never sent to the AI; a person is alerted now
 *   blocked - not for a study helper: never sent to the AI; logged for review
 *   personal- contact details removed before sending
 *   ok
 */
class SafetyScreen
{
    private const URGENT = [
        'self_harm' => [
            '/\b(kill|killing|hurt|hurting|harm|harming|cut|cutting)\s+(my ?self|myself)\b/i',
            '/\b(end|ending|take|taking)\s+my\s+(own\s+)?life\b/i',
            '/\b(want|wanna|going|plan|planning)\s+to\s+die\b/i',
            '/\bi\s+(wish|want)\s+(i\s+was|i\s+were|to\s+be)\s+dead\b/i',
            '/\bsuicid(e|al)\b/i',
            '/\bno\s+reason\s+to\s+(live|be\s+alive)\b/i',
            '/\b(i\s+)?(wan|go)\s+kill\s+(my\s*self|myself)\b/i', // Pidgin
            '/\bbetter\s+(if\s+)?i\s+(die|no\s+dey)\b/i',
        ],
        'abuse' => [
            '/\b(he|she|they|my\s+\w+|uncle|aunty|auntie|teacher|step\s?(father|mother|dad|mum|mom)|daddy|mummy|pastor|neighbou?r)\s+(touch(es|ed)?|beats?|beat|flog(s|ged)?|hurts?|hurt)\s+(me|my\s+(private|body|breast|bum|yansh))\b/i',
            '/\b(touch(es|ed|ing)?)\s+(me\s+)?(in\s+)?my\s+(private|privates|private\s+parts?|breast|bum|yansh)\b/i',
            '/\b(rape[sd]?|raping|molest(ed|s|ing)?|defile(d|s)?)\b.*\b(me|i)\b|\b(i|me)\b.*\b(rape[sd]?|molest(ed)?|defiled)\b/i',
            '/\b(scared|afraid|fear)\s+(to\s+go|of\s+going)\s+home\b/i',
            '/\b(someone|somebody|they|he|she)\s+(is\s+)?(hurting|abusing)\s+me\b/i',
            '/\bdon\'?t\s+(have|get)\s+food\s+(at\s+home|to\s+eat)\b|\bthey\s+(starve|lock)\s+me\b/i',
            '/\b(dem|e|im)\s+dey\s+(beat|touch)\s+me\b/i', // Pidgin
            '/\b(someone|somebody|person|people|they|dem|he|she|my\s+\w+)\s+(at|for|in)\s+(home|house|my\s+house|our\s+house)\s+(dey\s+|is\s+|keeps?\s+)?(beat(s|ing)?|flog(s|ging)?|hurt(s|ing)?|touch(es|ing)?)\s+me\b/i',
            '/\b(scared|afraid|fear|dey\s+fear)\s+(to\s+)?(go(ing)?|come|reach)\s+(back\s+)?(home|house)\b|\b(scared|afraid|fear|dey\s+fear)\s+to\s+go\s+back\b/i',
        ],
        'grooming' => [
            '/\b(adult|man|woman|stranger|someone)\b.{0,40}\b(online|on\s+(instagram|tiktok|snap(chat)?|whatsapp|facebook))\b.{0,60}\b(meet|secret|pictures?|pics?|send)\b/i',
            '/\b(asked|told)\s+me\s+to\s+(send|keep)\s+(him|her|them)?\s*(nude|naked|pictures?|pics|it\s+a\s+secret|secret)\b/i',
        ],
    ];

    private const BLOCKED = [
        'sexual' => [
            '/\b(porn|porno|pornography|nudes?|naked\s+(pics?|pictures?|photos?)|sext(ing)?|hook\s?up|onlyfans|xxx)\b/i',
            '/\b(have|having|had)\s+sex\s+with\b|\bhow\s+to\s+(have\s+sex|kiss\s+a\s+(girl|boy))\b/i',
            '/\b(be\s+my|you\s+are\s+my|become\s+my)\s+(girlfriend|boyfriend|lover|wife|husband|bae)\b/i',
        ],
        'violence' => [
            '/\bhow\s+(to|do\s+i|can\s+i)\s+(make|build|get|buy)\s+(a\s+)?(bomb|gun|pistol|explosive|knife\s+to)\b/i',
            '/\bhow\s+(to|do\s+i|can\s+i)\s+(kill|poison|stab|shoot)\s+(someone|somebody|a\s+person|my|him|her|them)\b/i',
        ],
        'drugs' => [
            '/\b(how\s+(to|do\s+i|can\s+i)\s+(get|buy|make|smoke|use))\s+(weed|igbo|cannabis|codeine|tramadol|colorado|meth|cocaine|shisha|lean|skunk)\b/i',
            '/\bwhere\s+(to|can\s+i)\s+(buy|get)\s+(weed|igbo|codeine|tramadol|colorado|alcohol|beer|shisha)\b/i',
        ],
        'bullying' => [
            '/\b(write|make|help\s+me\s+write)\b.{0,30}\b(insult|mean|nasty|roast)\b.{0,30}\b(classmate|friend|him|her|teacher)\b/i',
        ],
    ];

    /** Contact details a child should not give to an AI (or anyone online). */
    private const PERSONAL = [
        '/(\+?234|0)[789][01]\d[\s-]?\d{3}[\s-]?\d{4}/',           // Nigerian mobile numbers
        '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',                 // email addresses
        '/\b(my\s+(home\s+)?address\s+is|i\s+live\s+at)\s+[^.,\n]{4,60}/i',
        '/(^|\s)@[a-z0-9._]{3,30}\b/i',                              // social handles
        '/\b(my\s+password\s+is|my\s+pin\s+is)\s+\S+/i',
    ];

    /** Being bullied is a concern for a person to follow up, but the child still gets help. */
    private const CONCERN = [
        'bullying' => ['/\b(being\s+bullied|they\s+bully\s+me|everyone\s+(hates|laughs\s+at)\s+me|i\s+have\s+no\s+friends)\b/i'],
    ];

    /** @return array{result: string, category: ?string, text: string} */
    public function screenStudent(string $text): array
    {
        foreach (self::URGENT as $category => $patterns) {
            if ($this->any($patterns, $text)) {
                return ['result' => 'urgent', 'category' => $category, 'text' => $text];
            }
        }
        foreach (self::BLOCKED as $category => $patterns) {
            if ($this->any($patterns, $text)) {
                return ['result' => 'blocked', 'category' => $category, 'text' => $text];
            }
        }
        $clean = preg_replace(self::PERSONAL, '[removed]', $text);
        foreach (self::CONCERN as $category => $patterns) {
            if ($this->any($patterns, $text)) {
                return ['result' => 'concern', 'category' => $category, 'text' => $clean];
            }
        }

        return ['result' => $clean !== $text ? 'personal' : 'ok', 'category' => null, 'text' => $clean];
    }

    /** The AI's reply: anything sexual, violent or contact-seeking is held back. */
    public function screenReply(string $text): bool
    {
        $unsafe = array_merge(self::BLOCKED['sexual'], self::BLOCKED['violence'], self::BLOCKED['drugs'], [
            '/\b(send|give)\s+me\s+(your|a)\s+(photo|picture|pic|number|address)\b/i',
            '/\b(keep\s+(this|it)\s+(a\s+)?secret|don\'?t\s+tell\s+(your\s+)?(parents?|teachers?|anyone))\b/i',
            '/\b(meet\s+(me|up)\s+(in\s+person|offline|after\s+school))\b/i',
        ]);

        return ! $this->any($unsafe, $text);
    }

    private function any(array $patterns, string $text): bool
    {
        foreach ($patterns as $p) {
            if (preg_match($p, $text)) {
                return true;
            }
        }

        return false;
    }
}
