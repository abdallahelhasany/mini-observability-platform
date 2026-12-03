<?php

namespace Tests\Unit;

use App\Services\Errors\MessageNormalizer;
use PHPUnit\Framework\TestCase;

class MessageNormalizerTest extends TestCase
{
    public function test_it_replaces_the_changing_parts(): void
    {
        $n = new MessageNormalizer;

        $this->assertSame('Order <n> failed for <str>', $n->normalize("Order 4821 failed for 'ann'"));
        $this->assertSame('Lookup <uuid> missed', $n->normalize('Lookup 3f2504e0-4f89-11d3-9a0c-0305e82c3301 missed'));
        $this->assertSame('Mail to <email> bounced', $n->normalize('Mail to ann@example.com bounced'));
        $this->assertSame('Pointer <hex> invalid', $n->normalize('Pointer 0x7ffd12ab invalid'));
        $this->assertSame('Retry <n> of <n>', $n->normalize("Retry  3\nof 5"));
    }
}
