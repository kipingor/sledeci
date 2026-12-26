<?php

namespace App\Support;

/** Gaps in square brackets, such as [start date], that a person must fill in before a draft goes out. */
class DraftGaps
{
    private const CLAIMS = '/\b(?:certified|certification|accredited|licen[sc]ed|partner(?:s|ed|ship)?|award|guarantee[ds]?|discount|KRA|eTIMS)\b/i';

    /** The first gap left in the text, or null. Markdown links are not gaps. */
    public static function first(string $text): ?string
    {
        return preg_match('/\[[^\]\n]+\](?!\()/', $text, $gap) ? $gap[0] : null;
    }

    /** Turns numbers and claims that are not in the facts into gaps, so a person has to look at each one. */
    public static function mark(string $text, string $facts): string
    {
        preg_match_all('/\d+/', $facts, $known);

        // Gaps that are already there and the numbers of a list or heading stay as they are.
        $text = preg_replace_callback('/\[[^\]\n]+\]|^\s*(?:#+\s*)?\d+[.)]\s|\d+(?:[.,]\d+)*/m', function ($m) use ($known) {
            $isPlain = ctype_digit($m[0][0]) && ! preg_match('/\s$/', $m[0]);
            preg_match_all('/\d+/', $m[0], $said);

            return $isPlain && array_diff($said[0], $known[0]) !== [] ? "[check: {$m[0]}]" : $m[0];
        }, $text);

        return preg_replace_callback('/\[[^\]\n]+\]|'.trim(self::CLAIMS, '/i').'/i', fn ($m) => $m[0][0] === '[' || mb_stripos($facts, $m[0]) !== false ? $m[0] : "[check: {$m[0]}]", $text);
    }
}
