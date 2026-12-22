<?php

namespace App\Services\Outreach;

class AiJson
{
    /** The JSON object in an AI answer, even with words or code fences around it. */
    public static function parse(string $raw): array
    {
        preg_match('/\{.*\}/s', $raw, $m);
        $json = json_decode($m[0] ?? '', true);

        return is_array($json) ? $json : [];
    }
}
