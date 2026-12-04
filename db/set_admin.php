#!/usr/bin/env php
<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Models\User;

$callsign = $argv[1] ?? null;
$enabled = $argv[2] ?? '1';
if(!is_string($callsign) || $callsign === '' || !in_array($enabled, ['0', '1'], true)) {
    fwrite(STDERR, "Usage: php db/set_admin.php <callsign> [0|1]\n");
    exit(1);
}

$user = User::where('callsign', $callsign)->first();
if(!$user) {
    fwrite(STDERR, "No user found with callsign '{$callsign}'.\n");
    exit(1);
}

$user->admin = $enabled === '1';
$user->save();
printf("Admin access %s for %s.\n", $user->admin ? 'enabled' : 'disabled', $user->callsign);
