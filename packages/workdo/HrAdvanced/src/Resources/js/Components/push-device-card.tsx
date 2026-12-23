import { useCallback, useEffect, useState } from 'react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import { Bell, BellOff, BellRing, Send } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Section } from './leave-kit';

interface PushConfig {
    available: boolean;
    enabled: boolean;
    public_key: string | null;
    devices: number;
}

type DeviceState = 'checking' | 'unsupported' | 'denied' | 'off' | 'on';

const SCOPE = '/hr-advanced/';

function keyToBytes(base64Url: string): Uint8Array {
    const padded = (base64Url + '='.repeat((4 - (base64Url.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(padded);
    return Uint8Array.from(raw, c => c.charCodeAt(0));
}

function workerUrl(): string {
    try {
        return new URL(route('hra.push.worker'), window.location.origin).pathname;
    } catch {
        return '/hr-advanced/push-sw.js';
    }
}

async function activeRegistration(): Promise<ServiceWorkerRegistration> {
    const registration = await navigator.serviceWorker.register(workerUrl(), { scope: SCOPE });
    if (registration.active) {
        return registration;
    }
    const worker = registration.installing ?? registration.waiting;
    if (!worker) {
        return registration;
    }
    await new Promise<void>(resolve => {
        const done = () => {
            if (worker.state === 'activated') {
                worker.removeEventListener('statechange', done);
                resolve();
            }
        };
        worker.addEventListener('statechange', done);
        done();
    });
    return registration;
}

/**
 * Push notifications for this browser or phone. Each user switches it on for their own devices. Hidden while HR has not switched push on for the
 * company (unless alwaysShow: the settings page explains why it is not available there).
 */
export function PushDeviceCard({ alwaysShow = false }: { alwaysShow?: boolean }) {
    const { t } = useTranslation();
    const [config, setConfig] = useState<PushConfig | null>(null);
    const [state, setState] = useState<DeviceState>('checking');
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);

    const supported = typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

    const check = useCallback(async () => {
        try {
            const { data } = await axios.get<PushConfig>(route('hra.push.config'));
            setConfig(data);
            if (!supported) {
                setState('unsupported');
                return;
            }
            if (Notification.permission === 'denied') {
                setState('denied');
                return;
            }
            const registration = await navigator.serviceWorker.getRegistration(SCOPE);
            const subscription = registration ? await registration.pushManager.getSubscription() : null;
            setState(subscription ? 'on' : 'off');
            if (subscription && data.enabled) {
                // keeps the server copy of this device up to date (the address or keys may have changed)
                axios.post(route('hra.push.subscribe'), subscription.toJSON()).catch(() => undefined);
            }
        } catch {
            setState(supported ? 'off' : 'unsupported');
        }
    }, [supported]);

    useEffect(() => {
        void check();
    }, [check]);

    const fail = (text: string) => setMessage({ tone: 'error', text });

    const enable = async () => {
        if (!config?.public_key) {
            fail(t('Push notifications are not switched on for your company.'));
            return;
        }
        setBusy(true);
        setMessage(null);
        try {
            const permission = await Notification.requestPermission();
            if (permission !== 'granted') {
                setState(permission === 'denied' ? 'denied' : 'off');
                return;
            }
            const registration = await activeRegistration();
            let subscription = await registration.pushManager.getSubscription();
            if (subscription) {
                await subscription.unsubscribe(); // a leftover subscription may belong to an older key
            }
            subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyToBytes(config.public_key) });
            await axios.post(route('hra.push.subscribe'), subscription.toJSON());
            setState('on');
            setConfig({ ...config, devices: Math.max(1, config.devices + 1) });
            setMessage({ tone: 'ok', text: t('Notifications are on for this device.') });
        } catch (error) {
            const server = axios.isAxiosError(error) ? (error.response?.data as { message?: string } | undefined)?.message : null;
            fail(server || t('Notifications could not be switched on for this device.'));
        } finally {
            setBusy(false);
        }
    };

    const disable = async () => {
        setBusy(true);
        setMessage(null);
        try {
            const registration = await navigator.serviceWorker.getRegistration(SCOPE);
            const subscription = registration ? await registration.pushManager.getSubscription() : null;
            if (subscription) {
                const endpoint = subscription.endpoint;
                await subscription.unsubscribe();
                await axios.delete(route('hra.push.unsubscribe'), { data: { endpoint } });
            }
            setState('off');
            setMessage({ tone: 'ok', text: t('Notifications are off for this device.') });
        } catch {
            fail(t('Notifications could not be switched off for this device.'));
        } finally {
            setBusy(false);
        }
    };

    const sendTest = async () => {
        setBusy(true);
        setMessage(null);
        try {
            const { data } = await axios.post<{ status: string }>(route('hra.push.test'));
            const text: Record<string, string> = {
                sent: t('A test notification has been sent. It should appear in a few seconds.'),
                no_device: t('This user has no device with notifications switched on.'),
                not_configured: t('Push notifications are not available on this server.'),
                failed: t('The test notification could not be delivered.'),
            };
            setMessage({ tone: data.status === 'sent' ? 'ok' : 'error', text: text[data.status] ?? text.failed });
        } catch {
            fail(t('The test notification could not be delivered.'));
        } finally {
            setBusy(false);
        }
    };

    if (!alwaysShow && (!config || !config.available || !config.enabled)) {
        return null;
    }

    const blocked = !config?.available || !config?.enabled;
    const description = !config?.available
        ? t('Push notifications are not available on this server.')
        : !config?.enabled
            ? t('Push notifications are not switched on for your company yet. Switch them on above, then enable them on each device.')
            : state === 'unsupported'
                ? t('This browser cannot show push notifications. On an iPhone, add this site to the Home Screen first.')
                : state === 'denied'
                    ? t('Notifications are blocked for this site in the browser settings. Allow them there, then come back.')
                    : state === 'on'
                        ? t('This device gets a notification when an approval or alert needs you.')
                        : t('Get a notification on this device when an approval or alert needs you. The text never contains salary, loan or document numbers.');
    const Icon = state === 'on' ? BellRing : state === 'denied' || blocked ? BellOff : Bell;

    return (
        <Section title={t('Notifications on this device')}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex min-w-0 flex-1 items-start gap-3">
                    <Icon className={`mt-0.5 h-5 w-5 shrink-0 ${state === 'on' ? 'text-emerald-600' : 'text-muted-foreground'}`} />
                    <p className="min-w-0 text-sm text-muted-foreground">{description}</p>
                </div>
                {!blocked && state !== 'unsupported' && state !== 'denied' && state !== 'checking' && (
                    <div className="flex flex-wrap items-center gap-2">
                        {state === 'on' ? (
                            <>
                                <Button type="button" size="sm" variant="outline" disabled={busy} onClick={sendTest}><Send className="me-2 h-4 w-4" />{t('Send a test')}</Button>
                                <Button type="button" size="sm" variant="outline" disabled={busy} onClick={disable}><BellOff className="me-2 h-4 w-4" />{t('Turn off')}</Button>
                            </>
                        ) : (
                            <Button type="button" size="sm" disabled={busy} onClick={enable}><BellRing className="me-2 h-4 w-4" />{busy ? t('Please wait...') : t('Turn on')}</Button>
                        )}
                    </div>
                )}
            </div>
            {message && (
                <p role="status" className={`mt-3 text-sm ${message.tone === 'ok' ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700 dark:text-rose-400'}`}>{message.text}</p>
            )}
        </Section>
    );
}
