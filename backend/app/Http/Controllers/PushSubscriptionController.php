<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Notifications on this device: on and off. The browser asks the person first; this keeps its address. */
class PushSubscriptionController extends Controller
{
    /**
     * The services that browsers use. We send to the address that a browser names, so anything else could make
     * this server call an address of somebody's choice.
     */
    private const SERVICES = '#^https://(fcm\.googleapis\.com|([a-z0-9-]+\.)*push\.services\.mozilla\.com|([a-z0-9-]+\.)+notify\.windows\.com|([a-z0-9-]+\.)+push\.apple\.com)/\S+$#i';

    private const MAX_DEVICES = 10;

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->pushTopics() === [], 403);

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1024', 'regex:'.self::SERVICES],
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:100'],
        ], ['endpoint.regex' => 'This browser uses a notification service that we do not know.']);

        $user->updatePushSubscription($data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'], 'aes128gcm');

        // Old phones and browsers that were never turned off.
        $keep = $user->pushSubscriptions()->latest('updated_at')->latest('id')->take(self::MAX_DEVICES)->pluck('id');
        $user->pushSubscriptions()->whereNotIn('id', $keep)->delete();

        return $this->done();
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1024']]);
        $request->user()->deletePushSubscription($data['endpoint']);

        return $this->done();
    }
}
