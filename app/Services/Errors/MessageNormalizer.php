<?php

namespace App\Services\Errors;

/**
 * Strips the parts of an error message that change between occurrences of the same bug
 * (ids, uuids, hashes, emails, quoted values, numbers) so the message can be part of a fingerprint.
 */
class MessageNormalizer
{
    public function normalize(string $message): string
    {
        $m = trim($message);

        $replacements = [
            '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i' => '<uuid>',
            '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/' => '<email>',
            '/0x[0-9a-f]+/i' => '<hex>',
            '/\b(?=[0-9a-f]*\d)(?=[0-9a-f]*[a-f])[0-9a-f]{8,}\b/i' => '<hex>',
            '/"[^"]*"|\'[^\']*\'|`[^`]*`/' => '<str>',
            '/\d+(?:\.\d+)*/' => '<n>',
            '/\s+/' => ' ',
        ];

        foreach ($replacements as $pattern => $to) {
            $m = preg_replace($pattern, $to, $m) ?? $m;
        }

        return mb_substr($m, 0, 500);
    }
}
