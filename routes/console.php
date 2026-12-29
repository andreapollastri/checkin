<?php

use App\Models\AccessLog;
use App\Models\SecurityBlock;
use Illuminate\Support\Facades\Schedule;

// Updates: the one an administrator asked for starts within a minute; the nightly one
// runs while automatic updates are on (app:update, Administration → Updates).
Schedule::command('app:update pending')->everyMinute()->runInBackground();
Schedule::command('app:update apply --auto')->dailyAt(config('updates.time'))->runInBackground();

// Expired and revoked OAuth tokens and codes.
Schedule::command('passport:purge')->daily();

// The audit log keeps its entries for CHECKIN_AUDIT_RETENTION_DAYS days (GDPR): the older ones go every night,
// with the locks and blocks that ended long ago.
Schedule::command('model:prune', ['--model' => [AccessLog::class, SecurityBlock::class]])->dailyAt('03:30');

// The audit log is sealed as it grows (each entry linked to the one before) and checked every night:
// an entry changed, added or removed is told to the administrators (App\Audit\AuditChain).
Schedule::command('checkin:audit seal')->everyMinute()->withoutOverlapping(5);
Schedule::command('checkin:audit verify --alert')->dailyAt('03:45');

// Password links that expired, and accounts that never confirmed their address (CHECKIN_UNVERIFIED_RETENTION_DAYS).
Schedule::command('auth:clear-resets')->dailyAt('03:15');
Schedule::command('checkin:prune-accounts')->dailyAt('03:20');
