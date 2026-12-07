<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{id}', fn (User $user, int $id) => $user->id === $id);

Broadcast::channel('backoffice', fn (User $user) => $user->hasRole(User::ROLE_ADMIN, User::ROLE_MANAGER, User::ROLE_STAFF));
