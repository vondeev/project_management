import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const settings = window.itflowChatConfig;
if (settings?.key) {
    window.Pusher = Pusher;
    window.itflowEcho = new Echo({
        broadcaster: 'reverb', key: settings.key, wsHost: settings.host,
        wsPort: settings.port, wssPort: settings.port, forceTLS: settings.tls,
        enabledTransports: settings.tls ? ['wss'] : ['ws'],
        channelAuthorization: {
            endpoint: '/broadcasting/auth', transport: 'ajax',
            headers: {'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
        },
    });
    window.dispatchEvent(new Event('itflow-echo-ready'));
}
