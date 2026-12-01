const chatApi = '/chat/api';
const chatHeaders = {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content};
let chatRooms = [], chatRoom = null, chatOldest = null, chatNewest = 0, chatHasMore = false, chatLoading = false, chatEcho = null;
const chatSeen = new Set();
/* ── Tampilan: avatar berwarna per orang, nama panggilan, jam & pemisah tanggal ── */
const CHAT_PALETTE = {
    FARHAN: ['#3b82f6', '#1d4ed8'], JUHDI: ['#10b981', '#047857'], MOSUL: ['#f59e0b', '#b45309'], RAZIQ: ['#ef4444', '#b91c1c'],
    ZULFIAN: ['#8b5cf6', '#6d28d9'], RANGGA: ['#06b6d4', '#0e7490'], ARIS: ['#ec4899', '#be185d'], DAVI: ['#6366f1', '#4338ca'],
    DIMAS: ['#84cc16', '#4d7c0f'], ATHAR: ['#f97316', '#c2410c'], DESY: ['#d946ef', '#a21caf'], REZZA: ['#14b8a6', '#0f766e']
};
const CHAT_KEYS = Object.keys(CHAT_PALETTE);
function chatPerson(name) { const words = String(name || '').toUpperCase().split(/\s+/); return CHAT_KEYS.find(key => words.includes(key)) || null; }
function chatDisplayName(name) { return chatPerson(name) || name; }
function chatInitials(name) {
    const words = String(name || '').trim().split(/\s+/).filter(Boolean);
    if (!words.length) return '?';
    return (words.length === 1 ? words[0].slice(0, 2) : words[0][0] + words[words.length - 1][0]).toUpperCase();
}
function chatColors(name) {
    const key = chatPerson(name); if (key) return CHAT_PALETTE[key];
    let hash = 0; for (const char of String(name || '')) hash = (hash * 31 + char.charCodeAt(0)) >>> 0;
    return CHAT_PALETTE[CHAT_KEYS[hash % CHAT_KEYS.length]];
}
function chatAvatar(name, size = '') {
    const el = document.createElement('span'), [c1, c2] = chatColors(name);
    el.className = 'chat-avatar' + (size ? ' ' + size : ''); el.textContent = chatInitials(name); el.setAttribute('aria-hidden', 'true');
    el.style.setProperty('--c1', c1); el.style.setProperty('--c2', c2); return el;
}
function chatDate(value) {
    if (!value) return null;
    const date = new Date(String(value).includes('T') ? value : String(value).replace(' ', 'T'));
    return isNaN(date) ? null : date;
}
function chatDayKey(date) { return `${date.getFullYear()}-${date.getMonth()}-${date.getDate()}`; }
function chatDayLabel(date) {
    const today = new Date(), yesterday = new Date(Date.now() - 864e5);
    if (chatDayKey(date) === chatDayKey(today)) return 'Hari ini';
    if (chatDayKey(date) === chatDayKey(yesterday)) return 'Kemarin';
    return date.toLocaleDateString('id-ID', {day: 'numeric', month: 'long', year: 'numeric'});
}
function chatDaySeparator(label) {
    const sep = document.createElement('div'), text = document.createElement('span');
    sep.className = 'chat-day'; text.textContent = label; sep.append(text); return sep;
}
const chatOriginalTitle = document.title;
const chatTabId = crypto.randomUUID();
const chatNotifyChannel = typeof BroadcastChannel === 'function' ? new BroadcastChannel('itflow-chat-notify-' + window.itflowChatConfig.userId) : null;
const chatNotified = new Set();
const chatOpenTabs = new Map();
chatNotifyChannel?.addEventListener('message', event => { if (event.data?.id) chatNotified.add(event.data.id); });
chatNotifyChannel?.addEventListener('message', event => {
    if (event.data?.type === 'visible') chatOpenTabs.set(event.data.tab, {room: event.data.room, at: Date.now()});
    if (event.data?.type === 'closed') chatOpenTabs.delete(event.data.tab);
    if (event.data?.type === 'probe') announceVisibleChat();
    if (event.data?.type === 'read') refreshChatRooms();
});
function updateChatTitle(unread) { document.title = unread ? `(${unread}) ${chatOriginalTitle}` : chatOriginalTitle; }
function isVisibleChatRoom(roomId) {
    return chatRoom === roomId && document.body.classList.contains('chat-mode') && !document.hidden && document.hasFocus();
}
function announceVisibleChat() {
    chatNotifyChannel?.postMessage({type: 'visible', tab: chatTabId, room: isVisibleChatRoom(chatRoom) ? chatRoom : null});
}
chatNotifyChannel?.postMessage({type: 'hello', tab: chatTabId});
chatNotifyChannel?.addEventListener('message', event => {
    if (event.data?.type === 'hello' && event.data.tab !== chatTabId) announceVisibleChat();
});
async function claimChatNotification(id) {
    if (navigator.locks?.request) {
        return navigator.locks.request(`itflow-chat-${window.itflowChatConfig.userId}-${id}`, () => claimChatNotificationFallback(id));
    }
    return claimChatNotificationFallback(id);
}
function claimChatNotificationFallback(id) {
    if (chatNotified.has(id)) return false;
    const key = `itflow-chat-notify-${window.itflowChatConfig.userId}-${id}`;
    try {
        const last = JSON.parse(localStorage.getItem(key) || 'null');
        if (last && Date.now() - last.at < 30000) return false;
        localStorage.setItem(key, JSON.stringify({at: Date.now(), tab: chatTabId}));
        if (JSON.parse(localStorage.getItem(key)).tab !== chatTabId) return false;
    } catch (_) { /* BroadcastChannel still deduplicates within this tab. */ }
    chatNotified.add(id); chatNotifyChannel?.postMessage({id});
    return true;
}
function visibleChatOnAnotherTab(roomId) {
    return [...chatOpenTabs.values()].some(tab => tab.room === roomId && Date.now() - tab.at < 2000);
}
async function notifyChat(message, room) {
    if (!room || room.muted || visibleChatOnAnotherTab(message.room_id) || !(await claimChatNotification(message.id))) return;
    const title = `${message.sender} · ${room.name}`;
    const open = () => { window.focus(); showChatWorkspace(); refreshChatRooms().then(() => openChatRoom(message.room_id)); };
    playChatSound();
    if (document.hidden || !document.hasFocus()) {
        if ('Notification' in window && Notification.permission === 'granted') {
            const notification = new Notification('Chat IT', {body: title, tag: `itflow-chat-${message.id}`});
            notification.onclick = () => { notification.close(); open(); };
        }
        return;
    }
    if (typeof showToast === 'function') {
        showToast(title, 'info');
        const toast = document.getElementById('toastContainer')?.lastElementChild;
        if (toast) {
            toast.style.cursor = 'pointer'; toast.tabIndex = 0; toast.setAttribute('role', 'button');
            toast.setAttribute('aria-label', `Buka chat ${room.name}`);
            toast.addEventListener('click', open);
            toast.addEventListener('keydown', event => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); open(); } });
        }
    }
}

async function chatRequest(path, method = 'GET', body) {
    const response = await fetch(chatApi + path, {method, headers:chatHeaders, body:body ? JSON.stringify(body) : undefined});
    if (!response.ok) throw new Error((await response.json().catch(() => ({}))).message || 'Chat tidak dapat dimuat.');
    return response.json();
}
function chatError(message) { const el = document.getElementById('chatError'); el.textContent = message; el.hidden = !message; }
let chatAudio;
function playChatSound() {
    try {
        chatAudio ??= new (window.AudioContext || window.webkitAudioContext)();
        if (chatAudio.state !== 'running') return;
        const tone = chatAudio.createOscillator(), volume = chatAudio.createGain();
        tone.frequency.value = 660; volume.gain.setValueAtTime(.035, chatAudio.currentTime);
        volume.gain.exponentialRampToValueAtTime(.001, chatAudio.currentTime + .14);
        tone.connect(volume).connect(chatAudio.destination);
        tone.start(); tone.stop(chatAudio.currentTime + .14);
    } catch (_) { /* Audio is optional when the browser disallows playback. */ }
}
document.addEventListener('pointerdown', () => { try {
    chatAudio ??= new (window.AudioContext || window.webkitAudioContext)();
    if (chatAudio.state === 'suspended') chatAudio.resume();
} catch (_) { /* Audio is optional. */ } }, {passive:true, once:true});
function hideChatWorkspace(push = true) {
    const panel = document.getElementById('itflowChat'); if (!panel || panel.hidden) return;
    panel.hidden = true; document.body.classList.remove('chat-mode');
    chatRoom = null;
    announceVisibleChat();
    document.getElementById('navChatBtn')?.removeAttribute('aria-current');
    document.getElementById('activeScopeBoardBadge')?.classList.toggle('hidden', false);
    document.getElementById('activeScopeSubSep')?.classList.toggle('hidden', selectedSubProjectFilter === 'ALL');
    document.getElementById('activeScopeSubBadge')?.classList.toggle('hidden', selectedSubProjectFilter === 'ALL');
    const toolbar = panel.nextElementSibling;
    toolbar.hidden = false; toolbar.nextElementSibling.hidden = false;
    document.getElementById('activeScopeTitle').textContent = selectedBoardFilter === 'ALL' ? 'Semua Board IT' : boards[selectedBoardFilter] || selectedBoardFilter;
    if (push) history.pushState({}, '', '/board');
}
function showChatWorkspace(push = true) {
    const panel = document.getElementById('itflowChat'); if (!panel) return;
    document.body.classList.remove('dashboard-mode'); document.getElementById('atlDashboard')?.setAttribute('hidden', '');
    document.getElementById('activeScopeBoardBadge')?.classList.add('hidden');
    document.getElementById('activeScopeSubSep')?.classList.add('hidden');
    document.getElementById('activeScopeSubBadge')?.classList.add('hidden');
    panel.hidden = false; document.body.classList.add('chat-mode');
    announceVisibleChat();
    document.getElementById('navChatBtn')?.setAttribute('aria-current', 'page');
    const toolbar = panel.nextElementSibling;
    toolbar.hidden = true; toolbar.nextElementSibling.hidden = true;
    document.getElementById('activeScopeTitle').textContent = 'Chat IT';
    if (push && location.pathname !== '/chat') history.pushState({}, '', '/chat');
    refreshChatRooms(); if (chatRoom) catchUpChat();
}
async function refreshChatRooms() {
    try {
        const data = await chatRequest('/rooms'); chatRooms = data.rooms;
        const badge = document.getElementById('chatUnreadBadge'); badge.textContent = data.unread; badge.hidden = !data.unread;
        const headerBadge = document.getElementById('chatHeaderBadge'); headerBadge.textContent = data.unread; headerBadge.hidden = !data.unread;
        updateChatTitle(data.unread);
        document.getElementById('chatRooms').replaceChildren(...chatRooms.map(room => {
            const button = document.createElement('button'); button.type = 'button'; button.title = room.name;
            const label = document.createElement('span'); label.className = 'chat-room-name'; label.textContent = chatDisplayName(room.name);
            button.append(chatAvatar(room.name), label);
            if (room.unread) { const count = document.createElement('small'); count.textContent = room.unread; button.append(count); }
            button.classList.toggle('active', room.id === chatRoom); button.addEventListener('click', () => openChatRoom(room.id)); return button;
        }));
    } catch (error) { chatError(error.message); }
}
function appendChatMessage(message, prepend = false) {
    if (chatSeen.has(message.id)) return;
    chatSeen.add(message.id); chatNewest = Math.max(chatNewest, message.id); chatOldest = Math.min(chatOldest ?? message.id, message.id);
    const own = message.user_id === window.itflowChatConfig.userId, box = document.getElementById('chatMessages');
    const row = document.createElement('div'); row.className = 'chat-row'; row.classList.toggle('own', own);
    const item = document.createElement('div'); item.className = 'chat-message'; item.classList.toggle('own', own);
    const body = document.createElement('p'); body.textContent = message.body;
    if (!own) {
        const sender = document.createElement('small'); sender.textContent = chatDisplayName(message.sender);
        item.style.setProperty('--c1', chatColors(message.sender)[0]); item.append(sender);
        row.append(chatAvatar(message.sender, 'sm'));
    }
    item.append(body);
    const sent = chatDate(message.created_at);
    if (sent) {
        const time = document.createElement('time'); time.dateTime = sent.toISOString();
        time.textContent = sent.toLocaleTimeString('id-ID', {hour: '2-digit', minute: '2-digit'}); item.append(time);
        row.dataset.day = chatDayKey(sent); row.dataset.dayLabel = chatDayLabel(sent);
    }
    row.append(item); item.dataset.id = message.id;
    const day = row.dataset.day;
    if (prepend) {
        const first = box.querySelector(':scope > .chat-row');
        if (first && day && first.dataset.day === day) { const old = first.previousElementSibling; if (old?.classList.contains('chat-day')) old.remove(); }
        box.prepend(row); if (day) row.before(chatDaySeparator(row.dataset.dayLabel));
    } else {
        const last = box.lastElementChild;
        if (day && (!last || last.dataset.day !== day)) box.append(chatDaySeparator(row.dataset.dayLabel));
        box.append(row);
    }
}
async function markChatRead() {
    if (!isVisibleChatRoom(chatRoom)) return;
    try { await chatRequest(`/rooms/${chatRoom}/read`, 'POST', {last_read_id:chatNewest}); await refreshChatRooms(); chatNotifyChannel?.postMessage({type:'read'}); } catch (error) { chatError(error.message); }
}
async function openChatRoom(id) {
    chatRoom = id; chatOldest = null; chatNewest = 0; chatSeen.clear();
    announceVisibleChat();
    if (location.pathname === '/chat') history.replaceState({}, '', '/chat?room=' + encodeURIComponent(id));
    document.getElementById('chatMessages').replaceChildren();
    const room = chatRooms.find(item => item.id === id);
    document.getElementById('chatTitle').textContent = room ? chatDisplayName(room.name) : 'Chat';
    document.getElementById('chatHeadAvatar')?.replaceChildren(...(room ? [chatAvatar(room.name, 'lg')] : []));
    document.getElementById('chatMessages').dataset.empty = 'Belum ada pesan. Sapa dulu yuk!';
    const mute = document.getElementById('chatMute'); mute.hidden = false; mute.setAttribute('aria-pressed', String(room?.muted)); mute.textContent = room?.muted ? 'Aktifkan bunyi' : 'Bisukan';
    document.getElementById('chatBody').disabled = false; document.querySelector('#chatForm button').disabled = false;
    try { const data = await chatRequest(`/rooms/${id}/messages`); if (chatRoom !== id) return;
        data.messages.forEach(message => appendChatMessage(message)); chatHasMore = data.has_more;
        document.getElementById('chatMessages').scrollTop = document.getElementById('chatMessages').scrollHeight;
        await catchUpChat(); await markChatRead(); await refreshChatRooms();
    } catch (error) { chatError(error.message); }
}
async function catchUpChat() {
    if (!chatRoom) return;
    const id = chatRoom;
    try { let more; do { const result = await chatRequest(`/rooms/${id}/messages?after=${chatNewest}`); if (chatRoom !== id) return;
        result.messages.forEach(message => appendChatMessage(message)); more = result.messages.length === 100;
    } while (more); await markChatRead(); } catch (error) { chatError(error.message); }
}
document.getElementById('chatMessages')?.addEventListener('scroll', async event => {
    const el = event.currentTarget; if (el.scrollTop > 35 || !chatHasMore || chatLoading || !chatOldest) return;
    chatLoading = true; const id = chatRoom, height = el.scrollHeight;
    try { const result = await chatRequest(`/rooms/${id}/messages?before=${chatOldest}`); if (chatRoom !== id) return;
        result.messages.reverse().forEach(message => appendChatMessage(message, true)); chatHasMore = result.has_more;
        el.scrollTop = el.scrollHeight - height;
    } catch (error) { chatError(error.message); } finally { chatLoading = false; }
});
document.getElementById('chatForm')?.addEventListener('submit', async event => {
    event.preventDefault(); if (!chatRoom) return;
    const input = document.getElementById('chatBody'), body = input.value.trim(), button = event.currentTarget.querySelector('button'); if (!body || button.disabled) return;
    button.disabled = true;
    try { const result = await chatRequest(`/rooms/${chatRoom}/messages`, 'POST', {body}); input.value = ''; appendChatMessage(result.message); await markChatRead();
        const el = document.getElementById('chatMessages'); el.scrollTop = el.scrollHeight;
    } catch (error) { chatError(error.message); } finally { button.disabled = false; }
});
let searchTimer;
document.getElementById('chatSearch')?.addEventListener('input', event => {
    clearTimeout(searchTimer); const q = event.target.value.trim(), results = document.getElementById('chatSearchResults'); results.replaceChildren();
    if (q.length < 2) return;
    searchTimer = setTimeout(async () => { try { const data = await chatRequest('/users?q=' + encodeURIComponent(q)); if (document.getElementById('chatSearch').value.trim() !== q) return;
        data.users.forEach(user => { const button = document.createElement('button'), meta = document.createElement('span'), strong = document.createElement('strong'), nip = document.createElement('span');
            meta.className = 'chat-user-meta'; strong.textContent = chatDisplayName(user.name); nip.textContent = `NIP ${user.nip}`; meta.append(strong, nip);
            button.title = user.name; button.append(chatAvatar(user.name), meta);
            button.addEventListener('click', async () => { try { const room = await chatRequest(`/private/${user.id}`, 'POST'); await refreshChatRooms(); await openChatRoom(room.room); results.replaceChildren(); } catch (error) { chatError(error.message); } }); results.append(button);
        }); } catch (error) { chatError(error.message); } }, 250);
});
document.getElementById('chatMute')?.addEventListener('click', async () => { const room = chatRooms.find(item => item.id === chatRoom); if (!room) return;
    try { await chatRequest(`/rooms/${room.id}/mute`, 'PATCH', {muted:!room.muted}); await refreshChatRooms();
        const updated = chatRooms.find(item => item.id === chatRoom); document.getElementById('chatMute').textContent = updated.muted ? 'Aktifkan bunyi' : 'Bisukan';
        document.getElementById('chatMute').setAttribute('aria-pressed', String(updated.muted));
    } catch (error) { chatError(error.message); }
});
function attachChatEcho() {
    if (!window.itflowEcho || chatEcho) return;
    chatEcho = window.itflowEcho;
    const receive = async event => { if (event.user_id === window.itflowChatConfig.userId) return;
        try {
            const data = await chatRequest(`/rooms/${event.room_id}/messages?after=${Math.max(0, event.id - 1)}`);
            const message = data.messages.find(item => item.id === event.id);
            if (!message) return;
            if (isVisibleChatRoom(message.room_id)) {
                await claimChatNotification(message.id);
                appendChatMessage(message); document.getElementById('chatMessages').scrollTop = document.getElementById('chatMessages').scrollHeight;
                await markChatRead(); return;
            }
            if (document.hidden || !document.hasFocus()) {
                chatNotifyChannel?.postMessage({type:'probe'});
                await new Promise(resolve => setTimeout(resolve, 150));
            }
            await refreshChatRooms();
            await notifyChat(message, chatRooms.find(item => item.id === message.room_id));
        } catch (error) { chatError(error.message); }
    };
    chatEcho.private(`itflow.chat.user.${window.itflowChatConfig.userId}`).listen('.chat.message', receive);
    chatEcho.private('itflow.chat.general').listen('.chat.message', receive);
    chatEcho.connector.pusher.connection.bind('connected', () => { refreshChatRooms(); if (chatRoom) catchUpChat(); announceVisibleChat(); });
}
window.addEventListener('itflow-echo-ready', attachChatEcho);
document.addEventListener('visibilitychange', () => { announceVisibleChat(); if (!document.hidden) { refreshChatRooms(); if (chatRoom) catchUpChat(); } });
window.addEventListener('focus', () => { announceVisibleChat(); if (chatRoom) catchUpChat(); });
window.addEventListener('blur', announceVisibleChat);
window.addEventListener('pagehide', () => chatNotifyChannel?.postMessage({type:'closed', tab:chatTabId}));
document.addEventListener('DOMContentLoaded', async () => {
    const permission = document.createElement('button'); permission.type = 'button';
    permission.textContent = 'Aktifkan notifikasi desktop'; permission.className = 'chat-notification-permission';
    permission.hidden = !('Notification' in window) || Notification.permission !== 'default';
    permission.addEventListener('click', async () => { await Notification.requestPermission(); permission.hidden = true; });
    document.querySelector('.chat-search')?.before(permission);
    document.getElementById('chatHeaderBadge')?.addEventListener('click', () => showChatWorkspace());
    await refreshChatRooms(); attachChatEcho();
    const room = Number(new URLSearchParams(location.search).get('room'));
    if (location.pathname === '/chat' && chatRooms.some(item => item.id === room)) openChatRoom(room);
});
