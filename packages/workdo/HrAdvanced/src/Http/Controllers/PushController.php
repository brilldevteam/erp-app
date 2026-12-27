<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Workdo\HrAdvanced\Models\HrPushSubscription;
use Workdo\HrAdvanced\Services\Notifications\NotificationSettings;
use Workdo\HrAdvanced\Services\Notifications\PushDelivery;
use Workdo\HrAdvanced\Services\Notifications\PushKeys;

/**
 * Push notifications on this device. Every signed-in member of the company may switch push on for their own devices (no HR permission is
 * needed, like the alerts page); HR switches the feature on for the company in the alert settings (push_enabled).
 *
 * config GET    hra.push.config    -> JSON {available: bool (push library installed), enabled: bool (HR switched push on), public_key: string|null
 *                                          (VAPID key the browser subscribes to; only when enabled and available), devices: int (my devices)}
 * subscribe POST hra.push.subscribe  body: endpoint (https URL of a known push service), keys.p256dh, keys.auth -> JSON {ok, devices}; 422 when push is
 *                                          off, the address is not a known push service, or the keys are malformed. Re-subscribing the same browser updates it.
 * unsubscribe DELETE hra.push.subscribe body: endpoint -> JSON {ok, devices}
 * test      POST   hra.push.test (throttled) -> JSON {status: sent|no_device|not_configured|failed} a test push to my own devices only
 * worker    GET    hra.push.worker (/hr-advanced/push-sw.js, public, no data in it) -> the service worker script
 */
class PushController extends HrAdvancedController
{
    public function config(): JsonResponse
    {
        $cid = $this->cid();
        $available = PushDelivery::available();
        $enabled = NotificationSettings::pushEnabled($cid);
        $key = $available && $enabled ? (PushKeys::forCompany($cid)['public'] ?? null) : null;

        return response()->json([
            'available' => $available, 'enabled' => $enabled, 'public_key' => $key,
            'devices' => HrPushSubscription::forCompany($cid)->where('user_id', Auth::id())->count(),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $cid = $this->cid();
        if (!PushDelivery::available() || !NotificationSettings::pushEnabled($cid)) {
            return response()->json(['message' => __('Push notifications are not switched on for your company.')], 422);
        }
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1500'],
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'keys.auth' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
        ]);
        if (!PushDelivery::endpointAllowed($data['endpoint'])) {
            return response()->json(['message' => __('This device cannot receive push notifications from here.')], 422);
        }
        $hash = HrPushSubscription::hashOf($data['endpoint']);
        $attributes = [
            'user_id' => Auth::id(), 'endpoint_hash' => $hash, 'endpoint' => $data['endpoint'], 'p256dh' => $data['keys']['p256dh'], 'auth' => $data['keys']['auth'],
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255), 'failures' => 0,
        ];
        // The browser belongs to one user at a time: a row left by another user is taken over.
        $row = HrPushSubscription::where('endpoint_hash', $hash)->first();
        if ($row) {
            $row->forceFill($attributes + ['created_by' => $cid, 'creator_id' => Auth::id()])->save();
        } else {
            HrPushSubscription::createForCompany($cid, $attributes, Auth::id());
        }
        // At most 10 devices per user: the oldest ones go.
        $mine = HrPushSubscription::forCompany($cid)->where('user_id', Auth::id())->orderByDesc('updated_at')->orderByDesc('id')->pluck('id');
        if ($mine->count() > 10) {
            HrPushSubscription::forCompany($cid)->whereIn('id', $mine->slice(10)->all())->delete();
        }

        return response()->json(['ok' => true, 'devices' => min(10, $mine->count())]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1500']]);
        $cid = $this->cid();
        HrPushSubscription::forCompany($cid)->where('user_id', Auth::id())->where('endpoint_hash', HrPushSubscription::hashOf($data['endpoint']))->delete();

        return response()->json(['ok' => true, 'devices' => HrPushSubscription::forCompany($cid)->where('user_id', Auth::id())->count()]);
    }

    public function test(): JsonResponse
    {
        return response()->json(['status' => PushDelivery::sendTest($this->cid(), Auth::user())]);
    }

    /** The service worker: shows the notification and opens the link on this site when it is tapped. It holds no data and no secrets. */
    public function worker()
    {
        $script = <<<'JS'
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });
self.addEventListener('push', function (event) {
    var data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = {}; }
    event.waitUntil(self.registration.showNotification(String(data.title || 'HR Advanced'), {
        body: String(data.body || ''), tag: String(data.tag || 'hra'), lang: String(data.lang || ''), dir: data.dir === 'rtl' ? 'rtl' : 'ltr',
        data: { url: String(data.url || '/hr-advanced/alerts') }
    }));
});
self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    var target = new URL('/hr-advanced/alerts', self.location.origin).href;
    try {
        var wanted = new URL(event.notification.data && event.notification.data.url || '/hr-advanced/alerts', self.location.origin);
        if (wanted.origin === self.location.origin) { target = wanted.href; }
    } catch (e) {}
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
        for (var i = 0; i < list.length; i++) {
            if (list[i].url === target && 'focus' in list[i]) { return list[i].focus(); }
        }
        return self.clients.openWindow(target);
    }));
});
JS;

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'no-cache', 'Service-Worker-Allowed' => '/hr-advanced/',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
