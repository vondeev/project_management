const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/itflow/chat.js'), 'utf8');

function makeTab({hidden, shared, notifications, toasts, id}) {
    const notice = {hidden: true, textContent: '', onclick: null};
    const listeners = new Map();
    const context = vm.createContext({
        console,
        setTimeout: () => 0,
        clearTimeout: () => {},
        URLSearchParams,
        crypto: {randomUUID: () => `tab-${id}`},
        document: {
            title: 'Board ITFlow', hidden, body: {classList: {contains: () => false}},
            hasFocus: () => !hidden,
            querySelector: () => ({content: 'token'}),
            getElementById: key => key === 'chatNotice' ? notice : null,
            addEventListener: (event, callback) => listeners.set(event, callback),
        },
        window: {
            itflowChatConfig: {userId: 3},
            AudioContext: class { constructor() { this.state = 'suspended'; } },
            addEventListener: () => {}, focus: () => {},
        },
        navigator: {},
        localStorage: {
            getItem: key => shared.get(key) || null,
            setItem: (key, value) => shared.set(key, value),
        },
        BroadcastChannel: class {
            constructor() { this.listeners = []; }
            addEventListener(_event, callback) { this.listeners.push(callback); }
            postMessage(data) { for (const other of shared.channels) if (other !== this) other.listeners.forEach(callback => callback({data})); }
        },
        Notification: class {
            static permission = 'granted';
            constructor(title, options) { this.title = title; this.options = options; notifications.push(this); }
            close() {}
        },
        Date,
        showToast: (text, type) => toasts.push({text, type}),
    });
    context.document.getElementById = key => {
        if (key === 'chatNotice') return notice;
        if (key === 'toastContainer') return {lastElementChild: shared.toastElement || (shared.toastElement = {style: {}, setAttribute: () => {}, addEventListener: (name, callback) => { shared.toastHandlers[name] = callback; }})};
        return null;
    };
    const Channel = context.BroadcastChannel;
    context.BroadcastChannel = class extends Channel {
        constructor(...args) { super(...args); shared.channels.add(this); }
    };
    vm.runInContext(source, context);
    context.window.Notification = context.Notification;
    return {context, notice};
}

test('unread title and two tabs yield one metadata-only notification', async () => {
    const shared = new Map(); shared.channels = new Set(); shared.toastHandlers = {};
    const notifications = [], toasts = [];
    const background = makeTab({hidden: true, shared, notifications, toasts, id: 1});
    const foreground = makeTab({hidden: false, shared, notifications, toasts, id: 2});
    vm.runInContext('updateChatTitle(4)', background.context);
    assert.equal(background.context.document.title, '(4) Board ITFlow');
    vm.runInContext('updateChatTitle(0)', background.context);
    assert.equal(background.context.document.title, 'Board ITFlow');

    const message = {id: 51, room_id: 7, sender: 'Rekan', body: 'RAHASIA'};
    const room = {id: 7, name: 'IT General', muted: false};
    await vm.runInContext(`notifyChat(${JSON.stringify(message)}, ${JSON.stringify(room)})`, background.context);
    assert.equal(notifications.length, 1, `notification claim: ${JSON.stringify([...shared.entries()])}, permission: ${background.context.Notification.permission}, hidden: ${background.context.document.hidden}`);
    await vm.runInContext(`notifyChat(${JSON.stringify(message)}, ${JSON.stringify(room)})`, foreground.context);
    assert.equal(notifications.length, 1);
    assert.equal(notifications[0].options.body, 'Rekan · IT General');
    assert.equal(JSON.stringify(notifications).includes('RAHASIA'), false);
    await vm.runInContext(`notifyChat({id: 52, room_id: 7, sender: 'Rekan', body: 'RAHASIA'}, {id: 7, name: 'IT General', muted: true})`, foreground.context);
    assert.equal(toasts.length, 0);
    foreground.context.document.hidden = true;
    await vm.runInContext(`notifyChat({id: 54, room_id: 7, sender: 'Rekan', body: 'LAIN'}, ${JSON.stringify(room)})`, foreground.context);
    assert.equal(notifications.length, 2);
});

test('visible tab uses existing toast; click opens the correct private room', async () => {
    const shared = new Map(); shared.channels = new Set(); shared.toastHandlers = {};
    const notifications = [], toasts = [];
    const tab = makeTab({hidden: false, shared, notifications, toasts, id: 3});
    vm.runInContext('showChatWorkspace = () => { window.opened = true }; refreshChatRooms = () => Promise.resolve(); openChatRoom = id => { window.room = id }', tab.context);
    await vm.runInContext('notifyChat({id: 53, room_id: 12, sender: "Rina", body: "SANGAT RAHASIA"}, {id: 12, name: "Rina", muted: false})', tab.context);
    assert.equal(toasts[0].text, 'Rina · Rina');
    assert.equal(notifications.length, 0);
    shared.toastHandlers.click();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(tab.context.window.room, 12);
    assert.equal(JSON.stringify(toasts).includes('SANGAT RAHASIA'), false);
});
