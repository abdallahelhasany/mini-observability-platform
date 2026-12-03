<?php

namespace App\Services\Errors;

use App\Support\StackFrame;

/**
 * Reads the frames out of a stack trace in the formats the demo clients send:
 * PHP (getTraceAsString), Node/JS, Python and Java. Unrecognised lines are skipped.
 */
class StackTraceParser
{
    /** @return list<StackFrame> */
    public function parse(string $trace): array
    {
        $frames = [];

        foreach (preg_split('/\R/', $trace) ?: [] as $line) {
            $frame = $this->parseLine(trim($line));
            if ($frame !== null) {
                $frames[] = $frame;
            }
        }

        return $frames;
    }

    private function parseLine(string $line): ?StackFrame
    {
        if ($line === '') {
            return null;
        }

        // PHP: #0 /var/www/app/Pay.php(42): App\Pay->charge(Object(Order))
        if (preg_match('/^#\d+\s+(?<file>[^()]+)\((?<line>\d+)\):\s*(?<fn>[^(]+)/', $line, $m)) {
            return new StackFrame(trim($m['file']), trim($m['fn']), (int) $m['line']);
        }

        // Python: File "/app/pay.py", line 10, in charge
        if (preg_match('/^File "(?<file>[^"]+)", line (?<line>\d+), in (?<fn>.+)$/', $line, $m)) {
            return new StackFrame($m['file'], $m['fn'], (int) $m['line']);
        }

        // Java: at com.shop.Pay.charge(Pay.java:10)
        if (preg_match('/^at (?<fn>[\w.$<>]+)\((?<file>[\w.$]+\.java)(?::(?<line>\d+))?\)$/', $line, $m)) {
            return new StackFrame($m['file'], $m['fn'], isset($m['line']) ? (int) $m['line'] : null);
        }

        // JS with function name: at charge (/srv/app/pay.js:10:5)
        if (preg_match('/^at (?<fn>.+?) \((?<file>.+?):(?<line>\d+)(?::\d+)?\)$/', $line, $m)) {
            return new StackFrame($m['file'], $m['fn'], (int) $m['line']);
        }

        // JS anonymous: at /srv/app/pay.js:10:5
        if (preg_match('/^at (?<file>[^\s()]+?):(?<line>\d+)(?::\d+)?$/', $line, $m)) {
            return new StackFrame($m['file'], '<anonymous>', (int) $m['line']);
        }

        return null;
    }
}
