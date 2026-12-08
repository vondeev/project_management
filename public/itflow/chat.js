const chatApi = '/chat/api';
const chatHeaders = {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content};
let chatRooms = [], chatRoom = null, chatOldest = null, chatNewest = 0, chatHasMore = false, chatLoading = false, chatEcho = null;
const chatSeen = new Set();
const chatDrafts = new Map();
let chatSession = 0, chatOpening = false, chatSync = null, chatRoomListRequest = 0;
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
const chatTabId = globalThis.crypto?.randomUUID?.() ?? Math.random().toString(36).slice(2);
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
    return roomId != null && chatRoom === roomId && document.body.classList.contains('chat-mode') && !document.hidden && document.hasFocus();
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
function chatError(message) { const el = document.getElementById('chatError'); if (!el) return; el.textContent = message; el.hidden = !message; }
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

function setChatEmptyState(title, text) {
    const titleEl = document.getElementById('chatEmptyTitle');
    const textEl = document.getElementById('chatEmptyText');
    if (titleEl && title) titleEl.textContent = title;
    if (textEl) textEl.textContent = text;
}

function updateChatMuteUI(muted) {
    const mute = document.getElementById('chatMute');
    if (!mute) return;
    mute.hidden = false;
    mute.setAttribute('aria-pressed', String(Boolean(muted)));
    const label = mute.querySelector('.chat-mute-label');
    if (label) label.textContent = muted ? 'Aktifkan bunyi' : 'Bisukan';
    else mute.textContent = muted ? 'Aktifkan bunyi' : 'Bisukan';
}

function updateChatScrollButton() {
    const box = document.getElementById('chatMessages');
    const btn = document.getElementById('chatScrollBottom');
    if (!box || !btn) return;
    const distance = box.scrollHeight - box.scrollTop - box.clientHeight;
    btn.hidden = distance < 120;
}

function resizeChatInput() {
    const input = document.getElementById('chatBody');
    if (!input || input.tagName !== 'TEXTAREA') return;
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 120) + 'px';
}

function closeChatRoom() {
    chatSession++;
    chatRoom = null;
    chatOpening = false;
    chatHasMore = false;
    chatLoading = false;
    chatSync = null;
    const panel = document.getElementById('itflowChat');
    panel.classList.remove('has-room');
    document.getElementById('chatTitle').textContent = 'Pilih percakapan';
    document.getElementById('chatSubtitle').textContent = '';
    document.getElementById('chatHeadAvatar').replaceChildren();
    const box = document.getElementById('chatMessages');
    box.replaceChildren();
    box.removeAttribute('aria-busy');
    document.getElementById('chatMute').hidden = true;
    document.getElementById('chatBody').disabled = true;
    document.getElementById('chatForm').hidden = true;
    setChatEmptyState('Pilih percakapan', 'Buka percakapan atau cari rekan untuk mulai chat.');
    chatError('');
    updateChatScrollButton();
    announceVisibleChat();
}

function hideChatWorkspace(push = true) {
    const panel = document.getElementById('itflowChat'); if (!panel || panel.hidden) return;
    panel.hidden = true; document.body.classList.remove('chat-mode');
    closeChatRoom();
    document.getElementById('navChatBtn')?.removeAttribute('aria-current');
    document.getElementById('activeScopeBoardBadge')?.classList.toggle('hidden', false);
    document.getElementById('activeScopeSubSep')?.classList.toggle('hidden', selectedSubProjectFilter === 'ALL');
    document.getElementById('activeScopeSubBadge')?.classList.toggle('hidden', selectedSubProjectFilter === 'ALL');
    const toolbar = document.getElementById('itflowBoardToolbar');
    const board = document.getElementById('itflowBoardContent');
    toolbar.hidden = false; board.hidden = false;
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
    const toolbar = document.getElementById('itflowBoardToolbar');
    const board = document.getElementById('itflowBoardContent');
    toolbar.hidden = true; board.hidden = true;
    document.getElementById('activeScopeTitle').textContent = 'Chat IT';
    if (push && location.pathname !== '/chat') history.pushState({}, '', '/chat');
    const requestedRoom = Number(new URLSearchParams(location.search).get('room'));
    const session = chatSession;
    refreshChatRooms().then(rooms => {
        if (panel.hidden || session !== chatSession) return;
        const room = rooms?.find(item => item.id === requestedRoom);
        if (room && room.id !== chatRoom) openChatRoom(room.id, room);
        else if (chatRoom) Promise.resolve(catchUpChat()).then(markChatRead);
    });
}
async function refreshChatRooms() {
    const request = ++chatRoomListRequest;
    try {
        const data = await chatRequest('/rooms');
        if (request !== chatRoomListRequest) return data.rooms;
        chatRooms = data.rooms;
        const badge = document.getElementById('chatUnreadBadge'); badge.textContent = data.unread; badge.hidden = !data.unread;
        const headerBadge = document.getElementById('chatHeaderBadge'); headerBadge.textContent = data.unread; headerBadge.hidden = !data.unread;
        updateChatTitle(data.unread);
        document.getElementById('chatRooms').replaceChildren(...chatRooms.map(room => {
            const button = document.createElement('button'); button.type = 'button'; button.title = room.name;
            const meta = document.createElement('span'); meta.className = 'chat-room-meta';
            const label = document.createElement('span'); label.className = 'chat-room-name'; label.textContent = chatDisplayName(room.name);
            const sub = document.createElement('span'); sub.className = 'chat-room-sub'; sub.textContent = room.general ? 'Saluran umum tim IT' : 'Pesan langsung';
            meta.append(label, sub);
            button.append(chatAvatar(room.name), meta);
            if (room.muted || room.unread) {
                const tail = document.createElement('span'); tail.className = 'chat-room-tail';
                if (room.muted) {
                    const muted = document.createElement('span'); muted.className = 'chat-room-muted'; muted.title = 'Notifikasi dibisukan';
                    muted.innerHTML = '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.7 3A6 6 0 0 1 18 8a21.3 21.3 0 0 0 .6 5"/><path d="M17 17H3s3-2 3-9a4.67 4.67 0 0 1 .3-1.7"/><path d="m2 2 20 20"/></svg>';
                    tail.append(muted);
                }
                if (room.unread) { const count = document.createElement('small'); count.textContent = room.unread; tail.append(count); }
                button.append(tail);
            }
            button.classList.toggle('active', room.id === chatRoom);
            if (room.id === chatRoom) button.setAttribute('aria-current', 'true');
            button.addEventListener('click', () => openChatRoom(room.id)); return button;
        }));
        return chatRooms;
    } catch (error) { if (request === chatRoomListRequest) chatError(error.message); }
}
function appendChatMessage(message, prepend = false) {
    if (chatSeen.has(message.id)) return;
    chatSeen.add(message.id); chatNewest = Math.max(chatNewest, message.id); chatOldest = Math.min(chatOldest ?? message.id, message.id);
    const own = message.user_id === window.itflowChatConfig.userId, box = document.getElementById('chatMessages');
    const row = document.createElement('div'); row.className = 'chat-row'; row.classList.toggle('own', own);
    row.dataset.userId = String(message.user_id);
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
        if (first && day && first.dataset.day === day) {
            const old = first.previousElementSibling; if (old?.classList.contains('chat-day')) old.remove();
            if (first.dataset.userId === row.dataset.userId) first.classList.add('grouped');
        }
        box.prepend(row); if (day) row.before(chatDaySeparator(row.dataset.dayLabel));
    } else {
        const last = box.lastElementChild;
        if (day && (!last || last.dataset.day !== day)) box.append(chatDaySeparator(row.dataset.dayLabel));
        else if (last?.classList.contains('chat-row') && last.dataset.userId === row.dataset.userId && (!day || last.dataset.day === day)) {
            row.classList.add('grouped');
        }
        box.append(row);
    }
}
async function markChatRead() {
    if (chatOpening || !chatNewest || !isVisibleChatRoom(chatRoom)) return;
    const session = chatSession;
    try {
        await chatRequest(`/rooms/${chatRoom}/read`, 'POST', {last_read_id: chatNewest});
        await refreshChatRooms();
        chatNotifyChannel?.postMessage({type: 'read'});
    } catch (error) {
        if (session === chatSession) chatError(error.message);
    }
}
async function openChatRoom(id, room = chatRooms.find(item => item.id === id)) {
    const session = ++chatSession;
    chatRoom = id;
    chatOldest = null;
    chatNewest = 0;
    chatHasMore = false;
    chatLoading = false;
    chatOpening = true;
    chatSync = null;
    chatSeen.clear();
    chatError('');
    announceVisibleChat();
    document.getElementById('itflowChat').classList.add('has-room');
    if (location.pathname === '/chat') history.replaceState({}, '', '/chat?room=' + encodeURIComponent(id));
    const msgBox = document.getElementById('chatMessages');
    msgBox.replaceChildren();
    msgBox.setAttribute('aria-busy', 'true');
    document.getElementById('chatTitle').textContent = room ? chatDisplayName(room.name) : 'Chat';
    document.getElementById('chatSubtitle').textContent = room ? (room.general ? 'Saluran umum tim IT' : 'Pesan langsung') : '';
    document.getElementById('chatHeadAvatar').replaceChildren(...(room ? [chatAvatar(room.name, 'lg')] : []));
    setChatEmptyState('Memuat pesan?', '');
    updateChatMuteUI(room?.muted);
    updateChatScrollButton();
    const form = document.getElementById('chatForm');
    const bodyEl = document.getElementById('chatBody');
    form.hidden = false;
    form.querySelector('button').disabled = true;
    bodyEl.disabled = true;
    bodyEl.value = chatDrafts.get(id) ?? '';
    refreshChatRooms();
    try {
        const data = await chatRequest(`/rooms/${id}/messages`);
        if (session !== chatSession) return;
        data.messages.forEach(message => appendChatMessage(message));
        chatHasMore = data.has_more;
        chatOpening = false;
        setChatEmptyState('Belum ada pesan', 'Kirim pesan pertama untuk memulai percakapan.');
        msgBox.scrollTop = msgBox.scrollHeight;
        bodyEl.disabled = false;
        form.querySelector('button').disabled = false;
        resizeChatInput();
        await catchUpChat();
        if (session === chatSession) await markChatRead();
    } catch (error) {
        if (session === chatSession) {
            chatOpening = false;
            setChatEmptyState('Pesan gagal dimuat', 'Pilih percakapan ini lagi untuk mencoba ulang.');
            chatError(error.message);
        }
    } finally {
        if (session === chatSession) msgBox.removeAttribute('aria-busy');
    }
}
function catchUpChat() {
    if (!chatRoom || chatOpening) return;
    if (chatSync) return chatSync;
    const id = chatRoom, session = chatSession;
    chatSync = (async () => {
        const box = document.getElementById('chatMessages');
        try {
            let more;
            do {
                const result = await chatRequest(`/rooms/${id}/messages?after=${chatNewest}`);
                if (session !== chatSession) return;
                const nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 120;
                result.messages.forEach(message => appendChatMessage(message));
                if (nearBottom) box.scrollTop = box.scrollHeight;
                more = result.messages.length === 100;
            } while (more);
            updateChatScrollButton();
        } catch (error) {
            if (session === chatSession) chatError(error.message);
        }
    })().finally(() => { if (session === chatSession) chatSync = null; });
    return chatSync;
}
document.getElementById('chatMessages')?.addEventListener('scroll', async event => {
    const el = event.currentTarget;
    updateChatScrollButton();
    if (el.scrollTop > 35 || !chatHasMore || chatLoading || !chatOldest) return;
    chatLoading = true; const id = chatRoom, session = chatSession, height = el.scrollHeight, top = el.scrollTop;
    try { const result = await chatRequest(`/rooms/${id}/messages?before=${chatOldest}`); if (session !== chatSession) return;
        result.messages.reverse().forEach(message => appendChatMessage(message, true)); chatHasMore = result.has_more;
        el.scrollTop = top + el.scrollHeight - height;
    } catch (error) {
        if (session === chatSession) chatError(error.message);
    } finally {
        if (session === chatSession) chatLoading = false;
    }
});
document.getElementById('chatScrollBottom')?.addEventListener('click', () => {
    const el = document.getElementById('chatMessages');
    if (el) el.scrollTop = el.scrollHeight;
});
document.getElementById('chatBackBtn')?.addEventListener('click', () => {
    closeChatRoom();
    history.replaceState({}, '', '/chat');
    refreshChatRooms();
    document.getElementById('chatListTitle').focus({preventScroll: true});
});
document.getElementById('chatBody')?.addEventListener('input', event => {
    if (chatRoom) chatDrafts.set(chatRoom, event.currentTarget.value);
    resizeChatInput();
});
document.getElementById('chatBody')?.addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        document.getElementById('chatForm')?.requestSubmit();
    }
});
document.getElementById('chatForm')?.addEventListener('submit', async event => {
    event.preventDefault(); if (!chatRoom) return;
    const input = document.getElementById('chatBody'), body = input.value.trim(), button = event.currentTarget.querySelector('button'); if (!body || button.disabled) return;
    const room = chatRoom, session = chatSession, draft = input.value;
    button.disabled = true;
    chatError('');
    try {
        await chatRequest(`/rooms/${room}/messages`, 'POST', {body});
        if (chatDrafts.get(room) === draft) chatDrafts.delete(room);
        if (session !== chatSession) {
            refreshChatRooms();
            return;
        }
        if (input.value === draft) input.value = '';
        resizeChatInput();
        await chatSync;
        if (session !== chatSession) return;
        await catchUpChat();
        if (session !== chatSession) return;
        const el = document.getElementById('chatMessages');
        el.scrollTop = el.scrollHeight;
        updateChatScrollButton();
        await markChatRead();
    } catch (error) {
        if (session === chatSession) chatError(error.message);
    } finally {
        if (session === chatSession) button.disabled = false;
    }
});
function showChatSearchStatus(results, message) {
    const status = document.createElement('div');
    status.className = 'chat-search-empty';
    status.textContent = message;
    results.replaceChildren(status);
}

let searchTimer, searchVersion = 0;
document.getElementById('chatSearch')?.addEventListener('input', event => {
    clearTimeout(searchTimer);
    const version = ++searchVersion;
    const q = event.target.value.trim(), results = document.getElementById('chatSearchResults'); results.replaceChildren();
    const clearBtn = document.getElementById('chatSearchClear'); if (clearBtn) clearBtn.hidden = !event.target.value.length;
    if (q.length < 2) return;
    searchTimer = setTimeout(async () => { try { const data = await chatRequest('/users?q=' + encodeURIComponent(q)); if (version !== searchVersion) return;
        if (!data.users.length) {
            showChatSearchStatus(results, 'Tidak ada rekan yang cocok');
            return;
        }
        data.users.forEach(user => { const button = document.createElement('button'), meta = document.createElement('span'), strong = document.createElement('strong'), nip = document.createElement('span'), action = document.createElement('span');
            button.type = 'button'; meta.className = 'chat-user-meta'; strong.textContent = chatDisplayName(user.name); nip.textContent = `NIP ${user.nip}`; meta.append(strong, nip);
            action.className = 'chat-search-action'; action.textContent = 'Chat';
            button.title = user.name; button.append(chatAvatar(user.name), meta, action);
            button.addEventListener('click', async () => {
                const session = chatSession;
                button.disabled = true;
                try {
                    const room = await chatRequest(`/private/${user.id}`, 'POST');
                    const rooms = await refreshChatRooms();
                    if (version !== searchVersion || session !== chatSession) return;
                    results.replaceChildren();
                    document.getElementById('chatSearch').value = '';
                    if (clearBtn) clearBtn.hidden = true;
                    await openChatRoom(room.room, rooms?.find(item => item.id === room.room) ?? {name: user.name});
                } catch (error) {
                    if (version === searchVersion && session === chatSession) showChatSearchStatus(results, error.message);
                } finally {
                    button.disabled = false;
                }
            });
            results.append(button);
        });
    } catch (error) {
        if (version === searchVersion) showChatSearchStatus(results, error.message);
    } }, 250);
});
document.getElementById('chatSearchClear')?.addEventListener('click', () => {
    clearTimeout(searchTimer);
    searchVersion++;
    const input = document.getElementById('chatSearch'), results = document.getElementById('chatSearchResults'), clearBtn = document.getElementById('chatSearchClear');
    if (input) { input.value = ''; input.focus(); }
    if (results) results.replaceChildren();
    if (clearBtn) clearBtn.hidden = true;
});
document.getElementById('chatMute')?.addEventListener('click', async () => { const room = chatRooms.find(item => item.id === chatRoom); if (!room) return;
    try { await chatRequest(`/rooms/${room.id}/mute`, 'PATCH', {muted:!room.muted}); await refreshChatRooms();
        if (chatRoom === room.id) updateChatMuteUI(!room.muted);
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
                await chatSync;
                if (isVisibleChatRoom(message.room_id)) {
                    await catchUpChat();
                    if (isVisibleChatRoom(message.room_id)) await markChatRead();
                }
                return;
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
    chatEcho.connector.pusher.connection.bind('connected', () => { refreshChatRooms(); if (chatRoom) Promise.resolve(catchUpChat()).then(markChatRead); announceVisibleChat(); });
}
window.addEventListener('itflow-echo-ready', attachChatEcho);
document.addEventListener('visibilitychange', () => { announceVisibleChat(); if (!document.hidden) { refreshChatRooms(); if (chatRoom) Promise.resolve(catchUpChat()).then(markChatRead); } });
window.addEventListener('focus', () => { announceVisibleChat(); if (chatRoom) Promise.resolve(catchUpChat()).then(markChatRead); });
window.addEventListener('blur', announceVisibleChat);
window.addEventListener('pagehide', () => chatNotifyChannel?.postMessage({type:'closed', tab:chatTabId}));
document.addEventListener('DOMContentLoaded', () => {
    const permission = document.createElement('button'); permission.type = 'button';
    permission.textContent = 'Aktifkan notifikasi desktop'; permission.className = 'chat-notification-permission';
    permission.hidden = !('Notification' in window) || Notification.permission !== 'default';
    permission.addEventListener('click', async () => { await Notification.requestPermission(); permission.hidden = true; });
    document.querySelector('.chat-search')?.before(permission);
    document.getElementById('chatHeaderBadge')?.addEventListener('click', () => showChatWorkspace());
    attachChatEcho();
    if (location.pathname !== '/chat') refreshChatRooms();
});
