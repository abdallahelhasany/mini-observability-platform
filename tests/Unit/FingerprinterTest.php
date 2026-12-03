<?php

namespace Tests\Unit;

use App\Services\Errors\Fingerprinter;
use App\Services\Errors\MessageNormalizer;
use App\Services\Errors\StackTraceParser;
use PHPUnit\Framework\TestCase;

class FingerprinterTest extends TestCase
{
    private const TRACE = "#0 /srv/shop/releases/41/app/Services/PaymentGateway.php(88): App\\Services\\PaymentGateway->request()\n#1 /srv/shop/releases/41/app/Http/Controllers/PayController.php(31): App\\Services\\PaymentGateway->charge()\n#2 {main}";

    private function fp(): Fingerprinter
    {
        return new Fingerprinter(new StackTraceParser, new MessageNormalizer);
    }

    public function test_the_same_error_has_the_same_fingerprint(): void
    {
        $this->assertSame(
            $this->fp()->fingerprint('PaymentTimeout', 'Charge for order 4821 failed', self::TRACE),
            $this->fp()->fingerprint('PaymentTimeout', 'Charge for order 4821 failed', self::TRACE),
        );
    }

    public function test_a_changing_id_in_the_message_does_not_change_the_fingerprint(): void
    {
        $a = $this->fp()->fingerprint('PaymentTimeout', 'Charge for order 4821 timed out after 30s', self::TRACE);
        $b = $this->fp()->fingerprint('PaymentTimeout', 'Charge for order 99107 timed out after 45s', self::TRACE);

        $this->assertSame($a, $b);
    }

    public function test_uuids_emails_hashes_and_quoted_values_are_ignored(): void
    {
        $a = $this->fp()->fingerprint('E', "User 'ann' (ann@example.com) token 9f8e7d6c5b4a3210 request 3f2504e0-4f89-11d3-9a0c-0305e82c3301 failed", self::TRACE);
        $b = $this->fp()->fingerprint('E', "User 'bob' (bob@corp.test) token 11aa22bb33cc44dd request 7c9e6679-7425-40de-944b-e07fc1f90ae7 failed", self::TRACE);

        $this->assertSame($a, $b);
    }

    public function test_a_different_exception_class_does_not_group(): void
    {
        $this->assertNotSame(
            $this->fp()->fingerprint('PaymentTimeout', 'Charge failed', self::TRACE),
            $this->fp()->fingerprint('PaymentDeclined', 'Charge failed', self::TRACE),
        );
    }

    public function test_a_different_message_shape_does_not_group(): void
    {
        $this->assertNotSame(
            $this->fp()->fingerprint('E', 'Charge for order 1 timed out', self::TRACE),
            $this->fp()->fingerprint('E', 'Refund for order 1 timed out', self::TRACE),
        );
    }

    public function test_a_different_top_frame_does_not_group(): void
    {
        $other = "#0 /srv/shop/releases/41/app/Services/Warehouse.php(12): App\\Services\\Warehouse->reserve()\n#1 {main}";

        $this->assertNotSame(
            $this->fp()->fingerprint('E', 'Failed', self::TRACE),
            $this->fp()->fingerprint('E', 'Failed', $other),
        );
    }

    public function test_line_numbers_and_release_directories_do_not_split_an_issue(): void
    {
        $moved = str_replace(['releases/41', '(88)', '(31)'], ['releases/57', '(104)', '(33)'], self::TRACE);

        $this->assertSame(
            $this->fp()->fingerprint('E', 'Failed', self::TRACE),
            $this->fp()->fingerprint('E', 'Failed', $moved),
        );
    }

    public function test_the_top_frame_skips_vendor_code(): void
    {
        $trace = "#0 /srv/app/vendor/guzzlehttp/guzzle/src/Client.php(120): GuzzleHttp\\Client->send()\n#1 /srv/app/app/Services/Sync.php(20): App\\Services\\Sync->run()\n#2 {main}";

        $this->assertSame('app/Services/Sync.php#App\\Services\\Sync->run', $this->fp()->topFrameKey($trace));
    }

    public function test_it_reads_javascript_python_and_java_traces(): void
    {
        $js = "TypeError: x is undefined\n    at renderCart (/srv/web/app/cart.js:88:17)\n    at /srv/web/node_modules/react/index.js:10:2";
        $py = "Traceback (most recent call last):\n  File \"/srv/api/app/billing.py\", line 42, in charge\n    raise Timeout()";
        $java = "java.lang.IllegalStateException: boom\n\tat com.shop.Billing.charge(Billing.java:42)";

        $this->assertSame('app/cart.js#renderCart', $this->fp()->topFrameKey($js));
        $this->assertSame('app/billing.py#charge', $this->fp()->topFrameKey($py));
        $this->assertSame('Billing.java#com.shop.Billing.charge', $this->fp()->topFrameKey($java));
    }

    public function test_a_trace_with_no_frames_still_fingerprints(): void
    {
        $this->assertSame('unknown', $this->fp()->topFrameKey('no frames here'));
        $this->assertSame(64, strlen($this->fp()->fingerprint('E', 'x', 'no frames here')));
    }
}
