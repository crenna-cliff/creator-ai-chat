<?php

declare(strict_types=1);

namespace App\Domain\Handoff;

use App\Enums\HandoffReason;

/**
 * The deterministic half of the hybrid handoff detection: explicit requests for a person, recognised before any model call.
 * Contextual handoffs (a birthday greeting, a billing dispute) are the model's proposal, validated by the server.
 * Pure: text in, decision out.
 */
final class DirectRequestRule
{
    private const ASK = "(?:can|could|may|let|want|need|like|please|would|get|i'?d)\b";

    private const HUMAN_ONLY = [
        '~\b(?:only|just)\b[^.?!]{0,25}\b(?:from|by|with)\b[^.?!]{0,15}\b(?:nova|a human|a real person|a person|humans)\b~',
        "~\b(?:no more|stop|without|don'?t want|do not want|dont want)\b[^.?!]{0,15}\b(?:ai|bot|robot|assistant)\b~",
        '~\bhuman[- ]only\b~',
    ];

    private const CREATOR = [
        '~\b%ASK%[^.?!]{0,25}\b(?:talk|speak|chat)\w*\b[^.?!]{0,25}\b(?:to|with)\b\s+(?:the\s+)?(?:real\s+)?nova\b~',
        '~\b(?:want|need|get|bring|fetch)\b[^.?!]{0,15}\breal\s+nova\b~',
        '~\bget\s+(?:me\s+)?nova\b~',
        '~\bput\s+nova\s+on\b~',
    ];

    private const TEAM = [
        '~\b%ASK%[^.?!]{0,25}\b(?:talk|speak|chat)\w*\b[^.?!]{0,25}\b(?:to|with)\b\s+(?:a|an|some|the|your)\s+(?:real\s+)?(?:person|human|agent|someone|member|team|support|staff)\b~',
        '~\b(?:need|want|get me|give me)\b[^.?!]{0,10}\b(?:a|an|the)\s+(?:real\s+)?(?:person|human|agent|support)\b~',
        '~\b(?:someone|anyone|somebody)\b[^.?!]{0,20}\bteam\b~',
        '~\bteam\b[^.?!]{0,20}\bhelp\b~',
    ];

    public function classify(string $text): ?DirectRequest
    {
        $text = $this->normalise($text);

        if ($this->matches(self::HUMAN_ONLY, $text)) {
            return new DirectRequest(HandoffReason::ExplicitCreatorRequest, humanOnly: true);
        }

        if ($this->matches(self::CREATOR, $text)) {
            return new DirectRequest(HandoffReason::ExplicitCreatorRequest);
        }

        if ($this->matches(self::TEAM, $text)) {
            return new DirectRequest(HandoffReason::SupportRequired);
        }

        return null;
    }

    /**
     * @param  list<string>  $patterns
     */
    private function matches(array $patterns, string $text): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match(str_replace('%ASK%', self::ASK, $pattern), $text) === 1) {
                return true;
            }
        }

        return false;
    }

    private function normalise(string $text): string
    {
        return mb_strtolower(str_replace(['’', '‘'], "'", $text));
    }
}
