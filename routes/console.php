<?php

use App\Models\AccessLog;
use Illuminate\Support\Facades\Schedule;

// Updates: the one an administrator asked for starts within a minute; the nightly one
// runs while automatic updates are on (app:update, Administration → Updates).
Schedule::command('app:update pending')->everyMinute()->runInBackground();
Schedule::command('app:update apply --auto')->dailyAt(config('updates.time'))->runInBackground();

// Expired and revoked OAuth tokens and codes.
Schedule::command('passport:purge')->daily();

// The audit log keeps its entries for CHECKIN_AUDIT_RETENTION_DAYS days (GDPR): the older ones go every night.
Schedule::command('model:prune', ['--model' => [AccessLog::class]])->dailyAt('03:30');
