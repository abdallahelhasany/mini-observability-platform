<?php

namespace App\Services\Alerts;

use App\Models\AlertEvent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AlertNotifier
{
    public function notify(AlertEvent $event): void
    {
        Log::info('observability alert '.$event->kind, [
            'rule_id' => $event->alert_rule_id,
            'subject' => $event->subject,
            'message' => $event->message,
        ]);

        $url = config('observe.alert_webhook_url');
        if (! $url) {
            return;
        }

        try {
            Http::timeout(5)->post($url, [
                'kind' => $event->kind,
                'message' => $event->message,
                'observed' => $event->observed,
                'threshold' => $event->threshold,
                'occurred_at' => $event->occurred_at->toIso8601String(),
            ])->throw();
        } catch (\Throwable $e) {
            Log::warning('alert webhook failed: '.$e->getMessage());
        }
    }
}
