<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

foreach (['it', 'finance'] as $workspace) {
    $prefix = $workspace === 'it' ? 'itflow.chat' : 'itflow.chat.'.$workspace;
    Broadcast::channel($prefix.'.general', fn (User $user) => $user->is_active && $user->belongsToWorkspace($workspace));
    Broadcast::channel($prefix.'.user.{id}', fn (User $user, int $id) => $user->is_active
        && $user->id === $id && $user->belongsToWorkspace($workspace));
}
