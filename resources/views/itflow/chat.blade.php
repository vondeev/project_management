<main id="itflowChat" class="chat-shell" aria-label="Chat IT" hidden>
    <aside class="chat-conversations">
        <div class="chat-side-head">
            <h2>Chat IT</h2>
            <p>Ngobrol cepat dengan tim IT</p>
        </div>
        <div class="chat-search">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <label for="chatSearch" class="sr-only">Cari rekan (nama atau NIP)</label>
            <input id="chatSearch" type="search" placeholder="Cari nama atau NIP (min. 2 huruf)" autocomplete="off">
        </div>
        <div id="chatSearchResults"></div>
        <h3>Percakapan</h3>
        <div id="chatRooms"></div>
    </aside>
    <section class="chat-thread" aria-label="Pesan">
        <header>
            <div class="chat-head-info">
                <span id="chatHeadAvatar"></span>
                <h2 id="chatTitle">Pilih percakapan</h2>
            </div>
            <button id="chatMute" type="button" hidden aria-pressed="false">Bisukan</button>
        </header>
        <div id="chatMessages" role="log" aria-live="polite" data-empty="Pilih percakapan di sebelah kiri atau cari rekan untuk mulai chat"></div>
        <form id="chatForm">
            <label for="chatBody" class="sr-only">Pesan</label>
            <input id="chatBody" maxlength="5000" placeholder="Tulis pesan..." autocomplete="off" required disabled>
            <button type="submit" disabled aria-label="Kirim pesan">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                <span>Kirim</span>
            </button>
        </form>
        <p id="chatError" role="alert" hidden></p>
    </section>
</main>
