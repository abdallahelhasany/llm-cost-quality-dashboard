<?php

namespace App\Services\Alerts;

use App\Mail\AlertNotification;
use App\Models\AlertEvent;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AlertNotifier
{
    /** Send the notice for an event, if there is anywhere to send it. Returns whether it was sent. */
    public function send(AlertEvent $event): bool
    {
        $event->loadMissing('rule');
        $to = $event->rule->notify_email ?: config('dashboard.alert_recipient');

        if (! $to) {
            return false;
        }

        try {
            Mail::to($to)->send(new AlertNotification($event));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        $event->forceFill(['notified_at' => now()])->save();

        return true;
    }
}
