<?php

namespace App\Support;

final readonly class StackFrame
{
    public function __construct(
        public string $file,
        public string $function,
        public ?int $line,
    ) {}

    public function isVendor(): bool
    {
        return (bool) preg_match('#(^|/)(vendor|node_modules|site-packages|dist-packages)/#', $this->file)
            || str_starts_with($this->function, 'Illuminate\\')
            || str_starts_with($this->function, 'java.')
            || str_starts_with($this->function, 'sun.');
    }
}
