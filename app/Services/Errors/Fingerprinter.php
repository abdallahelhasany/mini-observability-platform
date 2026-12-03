<?php

namespace App\Services\Errors;

use App\Support\StackFrame;

/**
 * fingerprint = sha256(exception class | normalised message | top in-app frame).
 * The frame is identified by file and function only, never by line number,
 * so a release that merely shifts lines does not split an issue.
 */
class Fingerprinter
{
    public function __construct(
        private readonly StackTraceParser $parser,
        private readonly MessageNormalizer $normalizer,
    ) {}

    public function fingerprint(string $exceptionClass, string $message, string $stackTrace): string
    {
        return hash('sha256', implode('|', $this->parts($exceptionClass, $message, $stackTrace)));
    }

    /** @return array{0:string,1:string,2:string} */
    public function parts(string $exceptionClass, string $message, string $stackTrace): array
    {
        return [
            trim($exceptionClass),
            $this->normalizer->normalize($message),
            $this->topFrameKey($stackTrace),
        ];
    }

    public function topFrame(string $stackTrace): ?StackFrame
    {
        $frames = $this->parser->parse($stackTrace);

        foreach ($frames as $frame) {
            if (! $frame->isVendor()) {
                return $frame;
            }
        }

        return $frames[0] ?? null;
    }

    public function topFrameKey(string $stackTrace): string
    {
        $frame = $this->topFrame($stackTrace);

        if ($frame === null) {
            return 'unknown';
        }

        return $this->relativePath($frame->file).'#'.$frame->function;
    }

    /** Deploy directories differ per release, so keep the path from "app/" onwards or just the file name. */
    private function relativePath(string $file): string
    {
        $file = str_replace('\\', '/', $file);

        if (preg_match('#^(?:.*/)?(app/.+)$#', $file, $m)) {
            return $m[1];
        }

        return basename($file);
    }
}
