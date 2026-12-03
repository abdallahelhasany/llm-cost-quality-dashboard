<?php

namespace App\Console\Commands;

use App\Services\Alerts\AlertEvaluator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('alerts:evaluate')]
#[Description('Evaluate budget and quality alert rules against today\'s numbers')]
class EvaluateAlerts extends Command
{
    public function handle(AlertEvaluator $evaluator): int
    {
        $events = $evaluator->evaluate();

        foreach ($events as $event) {
            $this->line(sprintf('%s: rule #%d (%s) %s', $event->kind, $event->alert_rule_id, $event->rule->feature ?? 'all features', $event->rule->type->label()));
        }

        $this->info($events->count().' alert event(s) recorded.');

        return self::SUCCESS;
    }
}
