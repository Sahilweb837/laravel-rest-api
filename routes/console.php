<?php

use App\Models\Campaign;
use App\Services\CampaignDispatchService;
use App\Services\CrmBackupService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('crm:purge-expired-backups', function (CrmBackupService $backups) {
    $purged = $backups->purgeExpiredBackups();
    $this->info("Purged {$purged} expired CRM backup(s) older than 30 days.");
})->purpose('Delete CRM SQL and deleted-lead backups older than 30 days');

Artisan::command('campaigns:dispatch-due', function (CampaignDispatchService $campaigns) {
    $campaigns->ensureTables();
    $due = Campaign::query()
        ->where('status', 'scheduled')
        ->where('scheduled_at', '<=', now())
        ->get();

    $count = 0;
    foreach ($due as $campaign) {
        $campaigns->dispatchCampaign($campaign);
        $count++;
    }
    $this->info("Dispatched {$count} scheduled campaign(s).");
})->purpose('Dispatch scheduled Netcoder Campaigns whose scheduled_at has arrived');

Schedule::command('crm:purge-expired-backups')->daily();
Schedule::command('campaigns:dispatch-due')->everyMinute();
