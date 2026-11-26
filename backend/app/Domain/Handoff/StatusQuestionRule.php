<?php

declare(strict_types=1);

namespace App\Domain\Handoff;

/**
 * Recognises a fan asking about the outcome or timing of an open request, so the answer comes from the recorded status.
 * Pure: text in, decision out.
 */
final class StatusQuestionRule
{
    private const SUBJECT = "(?:it|that|the (?:video|greeting|hello|shout[- ]?out|request|message|reply)|my (?:video|greeting|request|message))\b";

    private const PATTERNS = [
        '~\b(?:any|an) (?:update|news)\b~',
        '~\bstatus\b~',
        '~\bhow (?:long|soon)\b~',
        '~\bhear back\b~',
        '~\b(?:has|have) (?:nova|she|anyone|someone|the team) (?:seen|read|replied|answered|responded|got|picked)\b~',
        '~\bdid (?:nova|she|anyone|the team) (?:see|get|read|reply|answer|respond)\b~',
        '~\b(?:is|will|would|can|could) %SUBJECT%[^.?!]{0,40}\b(?:ready|done|finished|happen|come|arrive|be here|sent|recorded)\b~',
        '~\bwhen (?:will|would|can|do) (?:i|it|she|nova|they|the team|%SUBJECT%)[^.?!]{0,40}\b(?:hear|get|see|ready|reply|answer|record|respond|done|come)\b~',
    ];

    public function matches(string $text): bool
    {
        $text = mb_strtolower(str_replace(['’', '‘'], "'", $text));

        foreach (self::PATTERNS as $pattern) {
            if (preg_match(str_replace('%SUBJECT%', self::SUBJECT, $pattern), $text) === 1) {
                return true;
            }
        }

        return false;
    }
}
