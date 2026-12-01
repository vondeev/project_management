<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('itflow.chat.general', fn (User $user) => $user->is_active);
Broadcast::channel('itflow.chat.user.{id}', fn (User $user, int $id) => $user->is_active && $user->id === $id);
