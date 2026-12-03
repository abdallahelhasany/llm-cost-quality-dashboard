<?php

namespace App\Mail;

use App\Models\AlertEvent;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AlertNotification extends Mailable
{
    public function __construct(public readonly AlertEvent $event) {}

    public function envelope(): Envelope
    {
        $rule = $this->event->rule;
        $scope = $rule->feature ?? 'all features';
        $verb = $this->event->kind === AlertEvent::BREACH ? 'Alert' : 'Recovered';

        return new Envelope(subject: "{$verb}: {$rule->type->label()} for {$scope}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.alert');
    }
}
