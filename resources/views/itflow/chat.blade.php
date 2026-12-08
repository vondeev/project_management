<main id="itflowChat" class="chat-shell" aria-label="Chat IT" hidden>
    <aside class="chat-conversations" aria-label="Daftar percakapan">
        <div class="chat-side-head">
            <h2 id="chatListTitle" tabindex="-1">Percakapan</h2>
        </div>
        <div class="chat-search">
            <svg class="chat-search-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <label for="chatSearch" class="sr-only">Cari rekan (nama atau NIP)</label>
            <input id="chatSearch" type="search" placeholder="Cari rekan berdasarkan nama atau NIP" autocomplete="off">
            <button id="chatSearchClear" type="button" class="chat-search-clear" hidden aria-label="Bersihkan pencarian">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>
        <div id="chatSearchResults" aria-live="polite"></div>
        <div id="chatRooms"></div>
    </aside>
    <section class="chat-thread" aria-label="Pesan">
        <header class="chat-thread-head">
            <div class="chat-head-info">
                <button id="chatBackBtn" type="button" class="chat-back-btn" aria-label="Kembali ke daftar percakapan">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                </button>
                <span id="chatHeadAvatar"></span>
                <div class="chat-head-copy">
                    <h2 id="chatTitle">Pilih percakapan</h2>
                    <p id="chatSubtitle" class="chat-head-sub"></p>
                </div>
            </div>
            <button id="chatMute" type="button" class="chat-mute-btn" hidden aria-pressed="false">
                <svg class="icon-bell" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                <svg class="icon-bell-off" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.7 3A6 6 0 0 1 18 8a21.3 21.3 0 0 0 .6 5"/><path d="M17 17H3s3-2 3-9a4.67 4.67 0 0 1 .3-1.7"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/><path d="m2 2 20 20"/></svg>
                <span class="chat-mute-label">Bisukan</span>
            </button>
        </header>
        <div class="chat-messages-wrap">
            <div id="chatMessages" role="log" aria-live="polite"></div>
            <div class="chat-empty" role="status">
                <div class="chat-empty-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 10h8"/><path d="M8 14h5"/></svg>
                </div>
                <strong id="chatEmptyTitle">Pilih percakapan</strong>
                <p id="chatEmptyText">Buka percakapan atau cari rekan untuk mulai chat.</p>
            </div>
            <button id="chatScrollBottom" type="button" class="chat-scroll-bottom" hidden aria-label="Ke pesan terbaru">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
            </button>
        </div>
        <p id="chatError" role="alert" hidden></p>
        <form id="chatForm" hidden>
            <div class="chat-composer">
                <label for="chatBody" class="sr-only">Pesan</label>
                <textarea id="chatBody" rows="1" maxlength="5000" placeholder="Tulis pesan?" aria-describedby="chatKeyboardHint" autocomplete="off" required disabled></textarea>
                <button type="submit" disabled aria-label="Kirim pesan">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                    <span>Kirim</span>
                </button>
            </div>
            <span id="chatKeyboardHint" class="sr-only">Enter untuk kirim. Shift+Enter untuk baris baru.</span>
        </form>
    </section>
</main>
