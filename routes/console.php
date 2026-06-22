<?php

use App\Domain\Approvals\EscalateOverdueApprovals;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('approvals:escalate', function (EscalateOverdueApprovals $action) {
    $count = $action->handle();
    $this->info("Escalated {$count} overdue approval request(s).");
})->purpose('Escalate approval requests whose current stage has breached its SLA');

// Hourly SLA sweep for overdue approvals.
Schedule::command('approvals:escalate')->hourly();
