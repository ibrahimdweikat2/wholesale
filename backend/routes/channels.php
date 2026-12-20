<?php

use App\Enums\PushTopic;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Who may listen to the live updates (docs/03 §12). Browsers ask at POST /api/broadcasting/auth.
*/
Broadcast::channel('staff', fn (User $user) => $user->isStaff());
Broadcast::channel('admin-alerts', fn (User $user) => $user->hears(PushTopic::Store));
